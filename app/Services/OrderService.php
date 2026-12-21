<?php

namespace App\Services;

use App\Models\ActivityLogs;
use App\Models\BlockedNumber;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\User;
use App\Support\Phone;
use App\Support\TradingDay;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Everything that changes an order goes through here. Postgres is the record: each change runs in
 * a transaction on a row-locked order. Redis (the cache store) is only the live layer on top:
 * a per-order lock so two people cannot close or edit the same tab at once, and a short-lived
 * cache of the open board. If Redis is unavailable, the lock is skipped (the row lock still
 * protects the data) and the board is read straight from the database.
 *
 * Orders never touch stock: the end-of-day inventory count stays the single source of truth.
 *
 * Business-rule failures throw \DomainException with a message that is safe to show to staff.
 */
class OrderService
{
    public const BOARD_CACHE_KEY = 'orders:board';

    public const MAX_QUANTITY = 200;

    /** How long a request waits for another person's change to the same order to finish. */
    public function __construct(private int $lockWaitSeconds = 5)
    {
    }

    /**
     * @param  array<int, int>  $items  product id => quantity
     *
     * @throws \DomainException
     */
    public function place(User $staff, string $customerName, string $customerPhone, array $items, ?string $notes = null): Order
    {
        $customerName = trim($customerName);
        $phone = Phone::normalize($customerPhone);

        if ($customerName === '') {
            throw new \DomainException('Enter a name for the customer.');
        }

        if (! $phone) {
            throw new \DomainException('Enter a valid Ghana mobile number for the customer.');
        }

        $this->assertNotBlocked($phone);

        $lines = $this->priceLines($items, $staff);

        $order = DB::transaction(function () use ($staff, $customerName, $phone, $lines, $notes) {
            // One order at a time per waiter. Locking the waiter's row makes two submits from two devices queue up.
            User::whereKey($staff->id)->lockForUpdate()->first();
            $this->assertNoOtherUnservedOrder($staff);

            $order = Order::create([
                'code' => app(OrderCodeService::class)->next('ORD', 4, 'Orders for this month are full. Try again next month.'),
                'channel' => Order::CHANNEL_COUNTER,
                'customer_name' => $customerName,
                'customer_phone' => $phone,
                'status' => Order::STATUS_PENDING,
                'payment_status' => Order::PAYMENT_UNPAID,
                'notes' => $notes ? trim($notes) : null,
                'taken_by' => $staff->id,
                'taken_by_name' => $staff->name ?? 'Unknown',
                'total' => 0,
            ]);

            $this->insertItems($order, $lines, $staff);
            $this->recalculate($order);
            app(FoodOrderService::class)->sync($order);

            $this->log($staff, 'order_create', "Placed {$order->code} for {$order->customer_name}", $order, ['total' => (float) $order->total]);

            return $order;
        });

        $this->flushBoard();

        return $order->load('items');
    }

    /** The customer's open tab, if they have one. Matches on the normalised phone; the oldest wins. */
    public function findOpenTab(string $customerPhone): ?Order
    {
        // Online orders are paid before they reach the bar, so they are never a tab to add to.
        $phone = Phone::normalize($customerPhone);

        if (! $phone) {
            return null;
        }

        return Order::open()->where('channel', Order::CHANNEL_COUNTER)->where('customer_phone', $phone)->orderBy('created_at')->orderBy('id')->first();
    }

    /**
     * A customer pays once, so a repeat order goes onto their open tab. Only when they have no open
     * tab is a new order created.
     *
     * @param  array<int, int>  $items  product id => quantity
     * @return array{0: Order, 1: bool} the order, and whether the items were added to an existing tab
     *
     * @throws \DomainException
     */
    public function placeOrAddToTab(User $staff, string $customerName, string $customerPhone, array $items, ?string $notes = null): array
    {
        $phone = Phone::normalize($customerPhone);

        if (! $phone) {
            throw new \DomainException('Enter a valid Ghana mobile number for the customer.');
        }

        $lock = $this->customerLock($phone);

        try {
            $tab = $this->findOpenTab($phone);

            if (! $tab) {
                return [$this->place($staff, $customerName, $phone, $items, $notes), false];
            }

            if (! $tab->canAddItemsBy($staff)) {
                // Waiters only see their own orders, so nothing about the other waiter's tab is revealed.
                throw new \DomainException('This customer already has an open tab with another waiter, so you cannot add to it here. Ask a manager or an admin to take the order.');
            }

            return [$this->addItems($tab, $staff, $items, $notes), true];
        } finally {
            try {
                $lock?->release();
            } catch (\Throwable) {
                // The lock expires on its own after 10 seconds.
            }
        }
    }

    /**
     * Add more items to an open order. The order goes back to the bartender's queue.
     *
     * @param  array<int, int>  $items  product id => quantity
     *
     * @throws \DomainException
     */
    public function addItems(Order $order, User $staff, array $items, ?string $notes = null): Order
    {
        $this->assertCounterOrder($order);
        $this->assertNotBlocked($order->customer_phone);

        $lines = $this->priceLines($items, $staff);
        $notes = $notes !== null ? trim($notes) : null;

        return $this->locked($order, function (Order $order) use ($staff, $lines, $notes) {
            $this->assertCanEdit($order, $staff, 'add items to it');
            $this->assertOpen($order);
            $this->assertNoOtherUnservedOrder($staff, $order);
            $this->assertNoActivePayment($order);

            // Same drink again while it is still waiting: bump the quantity instead of a second row.
            foreach ($lines as $line) {
                $existing = $order->items()
                    ->where('status', OrderItem::STATUS_PENDING)
                    ->where('product_id', $line['product_id'])
                    ->where('unit_price', $line['unit_price'])
                    ->first();

                if ($existing) {
                    $quantity = $existing->quantity + $line['quantity'];
                    $this->assertQuantity($quantity);
                    $existing->update(['quantity' => $quantity, 'line_total' => round($line['unit_price'] * $quantity, 2)]);
                } else {
                    $this->insertItems($order, [$line], $staff);
                }
            }

            $order->update([
                'status' => Order::STATUS_PENDING,
                'served_at' => null,
                'notes' => $notes ? trim(($order->notes ? $order->notes."\n" : '').$notes) : $order->notes,
            ]);
            $this->recalculate($order);
            app(FoodOrderService::class)->sync($order);

            $this->log($staff, 'order_add_items', "Added items to {$order->code}", $order, [
                'items' => collect($lines)->map(fn ($l) => $l['product_name'].' x'.$l['quantity'])->all(),
                'total' => (float) $order->total,
            ]);

            return $order;
        });
    }

    /**
     * Change the quantity of an item that is still waiting to be prepared. Zero removes it.
     *
     * @throws \DomainException
     */
    public function setItemQuantity(Order $order, User $staff, int $itemId, int $quantity): Order
    {
        $this->assertCounterOrder($order);

        return $this->locked($order, function (Order $order) use ($staff, $itemId, $quantity) {
            $this->assertCanEdit($order, $staff, 'change it');
            $this->assertOpen($order);
            $this->assertNoActivePayment($order);

            $item = $order->items()->whereKey($itemId)->first();

            if (! $item) {
                throw new \DomainException('That item is no longer on the order.');
            }

            if ($item->isLocked()) {
                throw new \DomainException('This item has already been prepared and can no longer be changed.');
            }

            if ($quantity > 0) {
                $this->assertQuantity($quantity);
                $item->update(['quantity' => $quantity, 'line_total' => round((float) $item->unit_price * $quantity, 2)]);
            } else {
                if ($order->items()->count() <= 1) {
                    throw new \DomainException('An order needs at least one item. Cancel the order instead.');
                }

                $item->delete();
            }

            $this->syncStatus($order);
            $this->recalculate($order);
            app(FoodOrderService::class)->sync($order);

            $this->log($staff, 'order_edit_item', "Changed {$item->product_name} on {$order->code}", $order, [
                'item' => $item->product_name,
                'quantity' => $quantity,
                'total' => (float) $order->total,
            ]);

            return $order;
        });
    }

    /**
     * The bar marks its drinks ready, the kitchen marks its food ready. The order becomes ready for
     * pickup once nothing is left to prepare at either.
     *
     * @throws \DomainException
     */
    public function markReady(Order $order, User $staff, string $station = OrderItem::STATION_BAR): Order
    {
        $ready = $this->markStationReady($order, $staff, $station);

        // The last station to finish makes the whole order ready. Tell an online customer then, once.
        if ($ready->isOnline() && $ready->status === Order::STATUS_READY) {
            app(OrderSmsNotifier::class)->ready($ready);
        }

        return $ready;
    }

    private function markStationReady(Order $order, User $staff, string $station): Order
    {
        $kitchen = $station === OrderItem::STATION_KITCHEN;

        // The page already limits the bar's button to orders, modify; the kitchen's right is checked here too
        // so nobody else (the bartender included) can mark food ready.
        if ($kitchen && ! $staff->hasPermission('modify', 'kitchen')) {
            throw new \DomainException('Only the kitchen can mark food as ready.');
        }

        return $this->locked($order, function (Order $order) use ($staff, $station, $kitchen) {
            if ($order->status !== Order::STATUS_PENDING) {
                throw new \DomainException('This order is not waiting to be prepared.');
            }

            $waiting = $order->items()->where('status', OrderItem::STATUS_PENDING)->where('station', $station);

            if (! $waiting->exists()) {
                throw new \DomainException($kitchen ? 'There is no food waiting on this order.' : 'There are no drinks waiting on this order.');
            }

            $waiting->update([
                'status' => OrderItem::STATUS_READY,
                'ready_at' => now(),
                'ready_by' => $staff->id,
            ]);

            if (! $order->items()->where('status', OrderItem::STATUS_PENDING)->exists()) {
                $order->update(['status' => Order::STATUS_READY, 'ready_at' => now(), 'ready_by' => $staff->id]);
            }

            app(FoodOrderService::class)->sync($order);

            $this->log($staff, 'order_ready', $kitchen ? "{$order->code}: food marked ready" : "{$order->code}: drinks marked ready", $order);

            return $order;
        });
    }

    /** Waiter: the order has been taken to the table; the tab stays open until paid. */
    public function serve(Order $order, User $staff): Order
    {
        $this->assertCounterOrder($order);

        // Serving is the waiter's job; the bartender prepares the order but does not hand it to the customer.
        if (! $staff->hasPermission('create', 'orders')) {
            throw new \DomainException('Only a waiter can serve an order to the customer.');
        }

        return $this->locked($order, function (Order $order) use ($staff) {
            if ($order->status !== Order::STATUS_READY) {
                throw new \DomainException('Only a ready order can be served.');
            }

            $order->update(['status' => Order::STATUS_SERVED, 'served_at' => now()]);
            app(FoodOrderService::class)->markPickedUp($order, $staff);

            $this->log($staff, 'order_served', "{$order->code} served", $order);

            return $order;
        });
    }

    /**
     * Close the tab, paid in cash. Mobile money goes through the payment gateway instead and is
     * completed by completeMobileMoneyPayment().
     *
     * @throws \DomainException
     */
    public function closeWithCash(Order $order, User $staff): Order
    {
        $this->assertCounterOrder($order);

        return $this->locked($order, function (Order $order) use ($staff) {
            $this->assertCanManage($order, $staff);

            if (! Order::canTakeCash($staff)) {
                throw new \DomainException('Only a manager or an admin can close a tab with cash. Use mobile money, or ask a manager.');
            }

            $this->assertNoActivePayment($order);

            return $this->settle($order, $staff, 'cash');
        });
    }

    /**
     * Cancel an order that has not been paid.
     *
     * @throws \DomainException
     */
    public function cancel(Order $order, User $staff, string $reason): Order
    {
        $this->assertCounterOrder($order);

        $reason = trim($reason);

        if ($reason === '') {
            throw new \DomainException('Please give a reason for cancelling the order.');
        }

        return $this->locked($order, function (Order $order) use ($staff, $reason) {
            $this->assertOpen($order);
            $this->assertNoActivePayment($order);

            if ($order->isPaid()) {
                throw new \DomainException('A paid order cannot be cancelled.');
            }

            $order->update([
                'status' => Order::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => $staff->id,
                'cancel_reason' => $reason,
            ]);
            app(FoodOrderService::class)->cancelFor($order);

            $this->log($staff, 'order_cancel', "Cancelled {$order->code}", $order, ['reason' => $reason, 'total' => (float) $order->total]);

            return $order;
        });
    }

    /**
     * Open orders grouped for the board. Plain arrays, so they are cheap to cache and to poll.
     *
     * @return array{pending: array, ready: array, served: array}
     */
    public function board(): array
    {
        try {
            return $this->cache()->remember(self::BOARD_CACHE_KEY, config('orders.board_cache_seconds', 5), fn () => $this->buildBoard());
        } catch (\Throwable $e) {
            Log::warning('Order board cache unavailable, reading from the database.', ['error' => $e->getMessage()]);

            return $this->buildBoard();
        }
    }

    public function flushBoard(): void
    {
        try {
            $this->cache()->forget(self::BOARD_CACHE_KEY);
        } catch (\Throwable $e) {
            Log::warning('Could not clear the order board cache.', ['error' => $e->getMessage()]);
        }
    }

    /** Unpaid, still-open tabs: the "pending debt" list. */
    public function unpaidTabs()
    {
        return Order::unpaid()->with('items')->orderBy('created_at','asc');
    }

    /**
     * Shared by cash settlement and (later) a confirmed mobile-money payment.
     *
     * @throws \DomainException
     */
    public function settle(Order $order, User $staff, string $method): Order
    {
        $this->assertCounterOrder($order);
        $this->assertOpen($order);

        if ($order->isPaid()) {
            throw new \DomainException('This order has already been paid.');
        }

        if ($order->status === Order::STATUS_PENDING) {
            throw new \DomainException('The bartender has not marked this order ready yet. Close the tab once it is ready.');
        }

        $order->update([
            'status' => Order::STATUS_CLOSED,
            'payment_status' => Order::PAYMENT_PAID,
            'payment_method' => $method,
            'paid_at' => now(),
            'closed_at' => now(),
            'closed_by' => $staff->id,
            'closed_by_name' => $staff->name ?? 'Unknown',
        ]);

        $this->log($staff, 'order_paid', "{$order->code} paid by {$method}: ₵".number_format((float) $order->total, 2), $order, [
            'payment_method' => $method,
            'total' => (float) $order->total,
        ]);

        return $order;
    }

    /**
     * Only admins, managers and the waiter who created the order may add to, edit or close it.
     *
     * @throws \DomainException
     */
    public function assertCanManage(Order $order, User $staff, string $action = 'close it'): void
    {
        if (! $order->canBeManagedBy($staff)) {
            throw new \DomainException("Only the waiter who took this order, a manager or an admin can {$action}.");
        }
    }

    /** Editing: managers, the order's waiter, and the bartender while the order is waiting to be prepared. */
    public function assertCanEdit(Order $order, User $staff, string $action = 'change it'): void
    {
        if (! $order->canAddItemsBy($staff)) {
            throw new \DomainException("Only the waiter who took this order, a manager or an admin can {$action}. The bartender can only change an order that is still waiting to be prepared.");
        }
    }

    /**
     * A waiter works one order at a time: while one of their orders is still pending or ready (not
     * yet served to the customer) they cannot take another. Admins, managers and the bartender
     * (everyone who sees all orders) are not held by this.
     */
    public function unservedOrderFor(?User $staff, ?Order $except = null): ?Order
    {
        if (! $staff || Order::seesAll($staff)) {
            return null;
        }

        return Order::where('taken_by', $staff->id)
            ->whereIn('status', [Order::STATUS_PENDING, Order::STATUS_READY])
            ->when($except, fn ($q) => $q->whereKeyNot($except->id))
            ->orderBy('id')
            ->first();
    }

    /**
     * @throws \DomainException
     */
    private function assertNoOtherUnservedOrder(User $staff, ?Order $except = null): void
    {
        if ($pending = $this->unservedOrderFor($staff, $except)) {
            throw new \DomainException("You still have {$pending->code} for {$pending->customer_name} that has not been served. Serve it to the customer before taking another order.");
        }
    }

    // ------------------------------------------------------------------ internals

    /**
     * Price the lines of an order. With a staff user, the item-type rights decide what may be ordered
     * (food_orders, drink_orders). With no staff user (an online order from a customer), food and
     * drinks are both allowed; every other check (price, sold out, stock, quantity) still applies.
     *
     * @param  array<int, int>  $items
     * @return list<array{product_id:int, product_name:string, unit_price:float, price_event_id:?int, quantity:int, station:string}>
     *
     * @throws \DomainException
     */
    public function priceLines(array $items, ?User $staff = null): array
    {
        $quantities = [];

        foreach ($items as $productId => $quantity) {
            $quantity = (int) $quantity;

            if ($quantity > 0) {
                $this->assertQuantity($quantity);
                $quantities[(int) $productId] = $quantity;
            }
        }

        if ($quantities === []) {
            throw new \DomainException('Add at least one item to the order.');
        }

        // Item-type rights are the only thing that decides what may be ordered: food_orders for
        // food, drink_orders for drinks. orders.create is now just serve/take payment. Checked on
        // the server for every order and every added item, whatever the screen offered.
        $canOrderFood = $staff ? $staff->hasPermission('create', 'food_orders') : true;
        $canOrderDrinks = $staff ? $staff->hasPermission('create', 'drink_orders') : true;

        if (! $canOrderFood && ! $canOrderDrinks) {
            throw new \DomainException('You are not allowed to place orders.');
        }

        $products = Product::whereIn('id', array_keys($quantities))->where('is_active', true)->with(['category', 'currentStock'])->get()->keyBy('id');

        // The price is the normal one, or the VIP price while a price day is running.
        $quotes = app(PriceService::class)->quotesNow($products);

        $lines = [];

        foreach ($quantities as $productId => $quantity) {
            $product = $products->get($productId);

            if (! $product) {
                throw new \DomainException('One of the items is no longer available.');
            }

            // Games (snooker) are played at the bar. A customer can never order them online.
            if (! $staff && $product->isGame()) {
                throw new \DomainException('Games can only be played at the bar, not ordered online.');
            }

            if ($product->isFood() && ! $canOrderFood) {
                throw new \DomainException('You can only order drinks here.');
            }

            if (! $product->isFood() && ! $canOrderDrinks) {
                throw new \DomainException('You can only order food here. Drinks are ordered by the waiters.');
            }

            if ((float) $product->selling_price <= 0) {
                throw new \DomainException("{$product->name} has no selling price yet.");
            }

            if ($product->isUnavailable()) {
                throw new \DomainException("{$product->name} is out of stock.");
            }

            $lines[] = [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'unit_price' => $quotes[$productId]['price'],
                'price_event_id' => $quotes[$productId]['event']?->id,
                'quantity' => $quantity,
                // Food is prepared by the kitchen; everything else by the bar.
                'station' => $product->isFood() ? OrderItem::STATION_KITCHEN : OrderItem::STATION_BAR,
            ];
        }

        return $lines;
    }

    /**
     * Switch a product off when it runs out during service, and back on when it returns. The
     * kitchen (kitchen.modify) switches food; the bar/managers (who see all orders) handle drinks
     * and may switch anything. A drink with no stock figure cannot be switched on: restock it first.
     *
     * @throws \DomainException
     */
    public function setAvailability(User $by, Product $product, bool $available): Product
    {
        $product->loadMissing(['category', 'currentStock']);

        $isFood = $product->isFood();

        $allowed = $isFood
            ? ($by->hasPermission('modify', 'kitchen') || Order::seesAll($by))
            : Order::seesAll($by);

        if (! $allowed) {
            throw new \DomainException($isFood
                ? 'Only the kitchen or a manager can switch food on or off.'
                : 'Only the bar or a manager can switch products on or off.');
        }

        if ($available && $product->isOutOfStock()) {
            throw new \DomainException("{$product->name} has no stock. Restock it on the Stocks page first.");
        }

        if ($available === ! $product->isSoldOut()) {
            return $product;
        }

        $product->forceFill([
            'sold_out_at' => $available ? null : now(),
            'sold_out_by_name' => $available ? null : ($by->name ?? 'Unknown'),
        ])->save();

        ActivityLogs::create([
            'user_id' => $by->id,
            'action_type' => $available ? 'product_switched_on' : 'product_switched_off',
            'description' => ($available ? 'Switched on ' : 'Switched off ')."{$product->name} for orders",
            'entity_type' => 'product',
            'entity_id' => $product->id,
            'metadata' => ['product' => $product->name, 'timestamp' => now()],
        ]);

        return $product;
    }

    private function insertItems(Order $order, array $lines, ?User $staff): void
    {
        foreach ($lines as $line) {
            $order->items()->create([
                'product_id' => $line['product_id'],
                'product_name' => $line['product_name'],
                'unit_price' => $line['unit_price'],
                'price_event_id' => $line['price_event_id'] ?? null,
                'quantity' => $line['quantity'],
                'line_total' => round($line['unit_price'] * $line['quantity'], 2),
                'status' => OrderItem::STATUS_PENDING,
                'station' => $line['station'] ?? OrderItem::STATION_BAR,
                'added_by' => $staff?->id,
                'added_by_name' => $staff ? ($staff->name ?? 'Unknown') : 'Online order',
            ]);
        }
    }

    /** The total is always the sum of the item rows, never a number sent from the browser. */
    private function recalculate(Order $order): void
    {
        $subtotal = round((float) $order->items()->sum('line_total'), 2);
        $total = $order->priceAfterDiscount($subtotal);

        $order->update([
            'subtotal' => $subtotal,
            'total' => $total,
            'discount_amount' => round($subtotal - $total, 2),
        ]);
    }

    /** After items change, make the order's status match what is left to prepare. */
    private function syncStatus(Order $order): void
    {
        if ($order->items()->where('status', OrderItem::STATUS_PENDING)->exists()) {
            $order->update(['status' => Order::STATUS_PENDING]);
        } elseif ($order->status === Order::STATUS_PENDING) {
            $order->update(['status' => Order::STATUS_READY, 'ready_at' => $order->ready_at ?? now()]);
        }
    }

    // ------------------------------------------------------------------ online orders (customers, paid by mobile money)

    /**
     * An order placed by a customer from home. It waits for its mobile-money payment (awaiting_payment)
     * and is not on any board until confirmOnlinePayment() moves it on. No staff user is involved, so
     * the waiter and tab rules do not apply; pricing and stock rules still do.
     *
     * @param  array<int, int>  $items  product id => quantity
     *
     * @throws \DomainException
     */
    public function placeOnline(string $customerName, string $customerPhone, string $fulfilment, ?string $deliveryAddress, array $items, ?string $notes, string $trackingToken, ?string $promoCode = null): Order
    {
        $customerName = trim($customerName);
        $phone = Phone::normalize($customerPhone);

        if ($customerName === '') {
            throw new \DomainException('Enter your name.');
        }

        if (! $phone) {
            throw new \DomainException('Enter a valid Ghana mobile number.');
        }

        if (! in_array($fulfilment, ['pickup', 'delivery'], true)) {
            throw new \DomainException('Choose pickup or delivery.');
        }

        $address = $fulfilment === 'delivery' ? trim((string) $deliveryAddress) : null;

        if ($fulfilment === 'delivery' && $address === '') {
            throw new \DomainException('Enter the address for delivery.');
        }

        $this->assertNotBlocked($phone);

        $lines = $this->priceLines($items, null);

        $order = DB::transaction(function () use ($customerName, $phone, $fulfilment, $address, $notes, $trackingToken, $lines, $promoCode) {
            // The code is locked and checked here, inside the transaction, so its maximum uses holds under load.
            $promo = filled($promoCode) ? app(PromoCodeService::class)->lockForRedemption($promoCode) : null;

            $order = Order::create([
                'code' => app(OrderCodeService::class)->next('ONL', 3, 'Online orders for this month are full. Try again next month.'),
                'promo_code_id' => $promo?->id,
                'promo_code' => $promo?->code,
                'discount_percent' => $promo?->percent,
                'channel' => Order::CHANNEL_ONLINE,
                'fulfilment' => $fulfilment,
                'delivery_address' => $address,
                'tracking_token' => $trackingToken,
                'customer_name' => $customerName,
                'customer_phone' => $phone,
                'status' => Order::STATUS_AWAITING_PAYMENT,
                'payment_status' => Order::PAYMENT_UNPAID,
                'notes' => $notes ? trim($notes) : null,
                'taken_by' => null,
                'taken_by_name' => 'Online order',
                'total' => 0,
            ]);

            $this->insertItems($order, $lines, null);
            $this->recalculate($order);

            return $order;
        });

        return $order->load('items');
    }

    /**
     * The payment was verified with Paystack: the order goes to the bar and kitchen. Idempotent, so
     * a repeated webhook or a second visit to the tracking page changes nothing. Returns true only for
     * the call that actually confirmed it (the caller then sends the customer's text).
     */
    public function confirmOnlinePayment(Order $order, OrderPayment $payment, string $method = 'momo'): bool
    {
        $confirmed = false;

        $this->locked($order, function (Order $order) use ($payment, $method, &$confirmed) {
            if ($order->status !== Order::STATUS_AWAITING_PAYMENT) {
                return $order;
            }

            $now = now();

            $order->update([
                'status' => Order::STATUS_PENDING,
                'payment_status' => Order::PAYMENT_PAID,
                'payment_method' => $method,
                'paid_at' => $now,
            ]);

            $payment->update(['status' => OrderPayment::STATUS_PAID, 'paid_at' => $now]);

            app(FoodOrderService::class)->sync($order);
            app(FoodSalesService::class)->refreshSavedDay(TradingDay::forInstant());

            $confirmed = true;

            return $order;
        });

        return $confirmed;
    }

    /**
     * The bartender or a manager hands a ready online order to the customer (picked up or delivered).
     * It was paid before it reached the bar, so nothing is collected here.
     *
     * @throws \DomainException
     */
    public function handOverOnline(Order $order, User $staff): Order
    {
        if (! $staff->hasPermission('modify', 'orders') && ! $staff->hasPermission('modify', 'order_debts')) {
            throw new \DomainException('Only the bartender or a manager can hand over an online order.');
        }

        return $this->locked($order, function (Order $order) use ($staff) {
            if (! $order->isOnline()) {
                throw new \DomainException('Only an online order is handed over here.');
            }

            if ($order->status !== Order::STATUS_READY) {
                throw new \DomainException('The bar and the kitchen have not finished this order yet.');
            }

            $order->update([
                'status' => Order::STATUS_CLOSED,
                'closed_at' => now(),
                'closed_by' => $staff->id,
                'closed_by_name' => $staff->name ?? 'Unknown',
            ]);

            $this->log($staff, 'order_handed_over', "{$order->code} handed over to {$order->customer_name} ({$order->fulfilment})", $order, [
                'channel' => Order::CHANNEL_ONLINE,
                'fulfilment' => $order->fulfilment,
            ]);

            return $order;
        });
    }

    /**
     * Online orders are paid and handed over; they are not edited, served or cancelled from the counter.
     *
     * @throws \DomainException
     */
    private function assertCounterOrder(Order $order): void
    {
        if ($order->isOnline()) {
            throw new \DomainException('Online orders are paid already. Hand them over from the Orders board; they cannot be changed here.');
        }
    }

    /** The block list: a blocked number cannot place orders or add to a tab (closing and paying are still allowed). */
    private function assertNotBlocked(?string $phone): void
    {
        if (BlockedNumber::isBlocked($phone)) {
            throw new \DomainException('This number is on the block list, so no orders can be placed for it.');
        }
    }

    private function assertOpen(Order $order): void
    {
        if (! $order->isOpen()) {
            throw new \DomainException('This order is already '.$order->status.'.');
        }
    }

    /** While a mobile-money prompt is out, the total must not change and the tab must not be settled another way. */
    private function assertNoActivePayment(Order $order): void
    {
        if ($order->payments()->active()->exists()) {
            throw new \DomainException('A mobile money payment is waiting for the customer to approve. Wait for it to finish, or cancel that payment attempt first.');
        }
    }

    private function assertQuantity(int $quantity): void
    {
        if ($quantity > self::MAX_QUANTITY) {
            throw new \DomainException('That quantity is too large. The most you can add for one item is '.self::MAX_QUANTITY.'.');
        }
    }

    /**
     * Run a change on a fresh, row-locked copy of the order, under a short Redis lock.
     */
    public function locked(Order $order, \Closure $callback): Order
    {
        $lock = null;

        try {
            $lock = $this->lock('order:'.$order->id);
            $lock->block($this->lockWaitSeconds);
        } catch (LockTimeoutException) {
            throw new \DomainException('Someone else is updating this order. Please wait 5 seconds, then try again.');
        } catch (\Throwable $e) {
            // Redis (or the lock store) is down: carry on, the database row lock still protects the order.
            Log::warning('Order lock unavailable, relying on the database lock.', ['error' => $e->getMessage()]);
            $lock = null;
        }

        try {
            $result = DB::transaction(function () use ($order, $callback) {
                $fresh = Order::lockForUpdate()->findOrFail($order->id);

                return $callback($fresh);
            });
        } finally {
            try {
                $lock?->release();
            } catch (\Throwable) {
                // The lock expires on its own after 10 seconds.
            }
        }

        $this->flushBoard();

        return $result->load('items');
    }

    /**
     * Serialises "has this customer got an open tab?" so two waiters ordering for the same customer
     * at once cannot create two tabs. Null when Redis is down: same posture as locked().
     */
    private function customerLock(string $phone): ?Lock
    {
        try {
            $lock = $this->lock('order-customer:'.$phone);
            $lock->block($this->lockWaitSeconds);

            return $lock;
        } catch (LockTimeoutException) {
            throw new \DomainException('Someone else is placing an order for this customer. Please wait 5 seconds, then try again.');
        } catch (\Throwable $e) {
            Log::warning('Customer lock unavailable, carrying on without it.', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /** The store behind the locks and the board cache: Redis in production (config/orders.php). */
    private function cache(): Repository
    {
        return Cache::store(config('orders.cache_store'));
    }

    /** An atomic lock from the orders store. Throws if that store cannot lock, which callers treat like Redis being down. */
    private function lock(string $name): Lock
    {
        $store = $this->cache()->getStore();

        if (! $store instanceof LockProvider) {
            throw new \RuntimeException('The orders cache store ['.get_class($store).'] does not support locks.');
        }

        return $store->lock($name, config('orders.lock_seconds', 10));
    }

    private function buildBoard(): array
    {
        $board = ['pending' => [], 'ready' => [], 'served' => []];

        $orders = Order::open()->with('items')->orderBy('created_at','desc')->orderBy('id')->get();
        $awaitingPayment = OrderPayment::active()->whereIn('order_id', $orders->pluck('id'))->pluck('order_id')->flip();

        $orders->each(function (Order $order) use (&$board, $awaitingPayment) {
            $hasReadyItems = $order->items->contains(fn ($i) => $i->isLocked());

            $board[$order->status][] = [
                'id' => $order->id,
                'code' => $order->code,
                'customer_name' => $order->customer_name,
                'customer_phone' => $order->customer_phone,
                'phone_masked' => Phone::mask($order->customer_phone),
                'status' => $order->status,
                'total' => (float) $order->total,
                'taken_by' => $order->taken_by !== null ? (int) $order->taken_by : null,
                'taken_by_name' => $order->taken_by_name,
                'online' => $order->isOnline(),
                'fulfilment' => $order->fulfilment,
                'delivery_address' => $order->delivery_address,
                'created_at' => $order->created_at->toIso8601String(),
                'is_new_round' => $order->status === Order::STATUS_PENDING && $hasReadyItems,
                'payment_pending' => $awaitingPayment->has($order->id),
                // What the bar and the kitchen still have to prepare.
                'bar_pending' => $order->items->contains(fn ($i) => $i->station === OrderItem::STATION_BAR && ! $i->isLocked()),
                'kitchen_pending' => $order->items->contains(fn ($i) => $i->station === OrderItem::STATION_KITCHEN && ! $i->isLocked()),
                'items' => $order->items->map(fn (OrderItem $i) => [
                    'id' => $i->id,
                    'name' => $i->product_name,
                    'quantity' => $i->quantity,
                    'status' => $i->status,
                    'station' => $i->station,
                    'line_total' => (float) $i->line_total,
                ])->all(),
            ];
        });

        return $board;
    }

    private function log(User $staff, string $action, string $description, Order $order, array $extra = []): void
    {
        ActivityLogs::create([
            'user_id' => $staff->id,
            'action_type' => $action,
            'description' => $description,
            'entity_type' => 'order',
            'entity_id' => $order->id,
            'metadata' => array_merge(['code' => $order->code, 'timestamp' => now()], $extra),
        ]);
    }
}
