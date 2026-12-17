<?php

namespace App\Services;

use App\Models\ActivityLogs;
use App\Models\Categories;
use App\Models\AppSetting;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\User;
use App\Services\Payments\PaystackException;
use App\Services\Payments\PaystackGateway;
use App\Support\Phone;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Online ordering from home: the public menu, the on/off switch, rate limits, the Paystack payment
 * (start, verify, webhook), expiry of unpaid orders and the hand-over. The order itself is placed and
 * confirmed by OrderService, so the bar, kitchen and stock rules stay in one place.
 */
class OnlineOrderService
{
    public const SETTING_ENABLED = 'online_ordering_enabled';

    public function __construct(
        private readonly OrderService $orders,
        private readonly PaystackGateway $paystack,
        private readonly OrderSmsNotifier $sms,
        private readonly PriceService $prices,
    ) {}

    // ------------------------------------------------------------------ switch

    public function isEnabled(): bool
    {
        return AppSetting::flag(self::SETTING_ENABLED, false);
    }

    /** @throws \DomainException */
    public function setEnabled(User $by, bool $enabled): void
    {
        if (! $by->hasPermission('modify', 'orders')) {
            throw new \DomainException('Only the bartender or a manager can switch online ordering on or off.');
        }

        AppSetting::putFlag(self::SETTING_ENABLED, $enabled, $by->id);

        ActivityLogs::create([
            'user_id' => $by->id,
            'action_type' => 'online_ordering_'.($enabled ? 'on' : 'off'),
            'description' => 'Online ordering turned '.($enabled ? 'on' : 'off'),
            'entity_type' => 'settings',
            'entity_id' => null,
            'metadata' => ['timestamp' => now()],
        ]);
    }

    // ------------------------------------------------------------------ menu

    /**
     * What a customer can order: active products with a price, in their category, with today's
     * price (VIP price days included) and whether they are sold out.
     *
     * @return Collection<int, array{category: string, items: list<array<string, mixed>>}>
     */
    /**
     * The items of a past order that can be ordered again right now, at today's prices.
     * Anything sold out, switched off, priced at zero or a game is left out and named in 'skipped'.
     *
     * @return array{items: array<int, int>, skipped: list<string>}
     */
    public function reorderable(Order $order): array
    {
        $lines = $order->items()->whereNotNull('product_id')->get()->groupBy('product_id');

        $products = Product::with(['category', 'currentStock'])
            ->whereIn('id', $lines->keys())
            ->get()
            ->keyBy('id');

        $items = [];
        $skipped = [];

        foreach ($lines as $productId => $rows) {
            $name = $rows->first()->product_name;
            $product = $products->get($productId);

            $orderable = $product
                && $product->is_active
                && (float) $product->selling_price > 0
                && ! $product->isGame()
                && ! $product->isUnavailable();

            if ($orderable) {
                $items[(int) $productId] = (int) $rows->sum('quantity');
            } else {
                $skipped[] = $name;
            }
        }

        return ['items' => $items, 'skipped' => $skipped];
    }

    public function menu(): Collection
    {
        $this->expireUnpaid();

        $products = Product::withoutImageData()
            ->with(['category', 'currentStock'])
            ->where('is_active', true)
            ->where('selling_price', '>', 0)
            // Snooker and other games are played at the bar, so they are never sold online.
            ->whereNotIn('category_id', Categories::gamesIds() ?: [0])
            ->orderBy('name')
            ->get()
            ->keyBy('id');

        $quotes = $this->prices->quotesNow($products);

        $foodIds = Categories::foodIds();

        return $products
            ->groupBy(fn (Product $product) => $product->category?->name ?? 'Other')
            ->map(fn (Collection $group, string $category) => [
                'category' => $category,
                'food' => in_array((int) $group->first()->category_id, $foodIds, true),
                'items' => $group->map(fn (Product $product) => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'price' => (float) ($quotes[$product->id]['price'] ?? $product->selling_price),
                    'image_url' => $product->imageUrl(),
                    'sold_out' => $product->isUnavailable(),
                ])->values()->all(),
            ])
            // Food first, then everything else (drinks), each group alphabetically.
            ->sortBy(fn (array $section) => ($section['food'] ? '0' : '1').$section['category'])
            ->values();
    }

    // ------------------------------------------------------------------ placing

    /**
     * Place an order from the public page: rate limits first, then the order, then the Paystack
     * payment. Returns the order and the Paystack page the customer goes to.
     *
     * @param  array<int, int>  $items  product id => quantity
     *
     * @return array{order: Order, redirect_url: string}
     *
     * @throws \DomainException
     */
    public function placeAndStartPayment(array $input, array $items, string $ip, ?string $deviceId): array
    {
        if (! $this->isEnabled()) {
            throw new \DomainException('Online ordering is closed right now. Please try again later.');
        }

        $phone = Phone::normalize((string) ($input['phone'] ?? ''));

        $this->expireUnpaid();
        $this->assertWithinLimits($phone, $ip, $deviceId);

        $order = $this->orders->placeOnline(
            (string) ($input['name'] ?? ''),
            (string) ($input['phone'] ?? ''),
            (string) ($input['fulfilment'] ?? ''),
            $input['address'] ?? null,
            $items,
            $input['notes'] ?? null,
            Str::random(48),
            $input['promo_code'] ?? null,
        );

        $this->recordPlaced($phone, $ip, $deviceId);

        Log::info('Online order placed', ['order' => $order->code, 'phone' => Phone::mask($order->customer_phone), 'total' => (float) $order->total]);

        // A code that takes the whole bill leaves nothing to pay, so the order is confirmed here and Paystack is not called.
        if ((float) $order->total <= 0) {
            return ['order' => $order, 'redirect_url' => $this->confirmFree($order)];
        }

        return ['order' => $order, 'redirect_url' => $this->startPayment($order)];
    }

    /**
     * An order fully covered by a 100% promo code: recorded as paid with a zero amount and sent to the bar
     * straight away. Returns the tracking page the customer is sent to.
     */
    private function confirmFree(Order $order): string
    {
        $payment = OrderPayment::create([
            'order_id' => $order->id,
            'client_reference' => 'FREE-'.$order->code,
            'phone' => $order->customer_phone,
            'channel' => 'promo',
            'amount' => 0,
            'status' => OrderPayment::STATUS_INITIATED,
        ]);

        if ($this->orders->confirmOnlinePayment($order->fresh(), $payment->fresh(), 'promo')) {
            $this->sms->received($order->fresh());
        }

        return route('online.track', ['code' => $order->code, 't' => $order->tracking_token]);
    }

    /** @throws \DomainException */
    private function assertWithinLimits(?string $phone, string $ip, ?string $deviceId): void
    {
        $limits = config('online_orders.limits');

        if ($phone) {
            $open = Order::where('channel', Order::CHANNEL_ONLINE)
                ->where('customer_phone', $phone)
                ->whereIn('status', [Order::STATUS_AWAITING_PAYMENT, Order::STATUS_PENDING, Order::STATUS_READY])
                ->latest('created_at')
                ->get();

            if ($open->count() >= $limits['phone_open']) {
                throw new \DomainException($this->openOrderMessage($open->first()));
            }

            $this->throttle('online-order:phone:'.$phone, $limits['phone_per_hour'], 'This number has placed too many orders.');
        }

        $this->throttle('online-order:ip:'.$ip, $limits['ip_per_hour'], 'Too many orders from this network.');

        if ($deviceId) {
            $this->throttle('online-order:device:'.$deviceId, $limits['device_per_hour'], 'This device has placed too many orders.');
        }
    }

    /** @throws \DomainException */
    private function throttle(string $key, int $max, string $message): void
    {
        if (RateLimiter::tooManyAttempts($key, $max)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));

            throw new \DomainException("{$message} Try again in {$this->minutes($minutes)}.");
        }
    }

    /** Says how long ago the customer's open order was placed, and how long they have to pay it. */
    private function openOrderMessage(Order $order): string
    {
        $placed = $this->minutes(max(1, (int) $order->created_at->diffInMinutes(now())));

        if ($order->status === Order::STATUS_AWAITING_PAYMENT) {
            return "Your order {$order->code} was placed {$placed} ago and is waiting for payment. Pay within {$this->minutes($this->minutesToPay($order))} or it is cancelled. You can place another order after that.";
        }

        return "Your order {$order->code} was placed {$placed} ago and is still being prepared. Please wait until it is ready before placing another order.";
    }

    /** Minutes left for the customer to pay this order before it is cancelled. At least 1. */
    public function minutesToPay(Order $order): int
    {
        $deadline = $order->created_at->copy()->addMinutes((int) config('online_orders.payment_window_minutes', 30));

        return max(1, (int) ceil(now()->diffInSeconds($deadline, false) / 60));
    }

    private function minutes(int $count): string
    {
        return $count.' '.($count === 1 ? 'minute' : 'minutes');
    }

    private function recordPlaced(?string $phone, string $ip, ?string $deviceId): void
    {
        if ($phone) {
            RateLimiter::hit('online-order:phone:'.$phone, 3600);
        }

        RateLimiter::hit('online-order:ip:'.$ip, 3600);

        if ($deviceId) {
            RateLimiter::hit('online-order:device:'.$deviceId, 3600);
        }
    }

    // ------------------------------------------------------------------ payment

    /**
     * Start a Paystack checkout for the order. Each attempt has its own reference, built from the
     * order and the customer's phone: ONL-{id}-{phone}-{attempt}.
     *
     * @throws \DomainException
     */
    public function startPayment(Order $order): string
    {
        if ($order->status !== Order::STATUS_AWAITING_PAYMENT) {
            throw new \DomainException('This order is already paid.');
        }

        $attempt = $order->payments()->count() + 1;
        $reference = sprintf('ONL-%d-%s-%d', $order->id, ltrim((string) $order->customer_phone, '+'), $attempt);

        $payment = OrderPayment::create([
            'order_id' => $order->id,
            'client_reference' => $reference,
            'phone' => $order->customer_phone,
            'channel' => 'paystack',
            'amount' => $order->total,
            'status' => OrderPayment::STATUS_INITIATED,
            'expires_at' => now()->addMinutes((int) config('online_orders.payment_window_minutes', 30)),
        ]);

        try {
            $url = $this->paystack->initialize(
                $reference,
                $this->payerEmail($order),
                $this->pesewas((float) $order->total),
                (string) config('paystack.currency', 'GHS'),
                route('online.track', ['code' => $order->code, 't' => $order->tracking_token]),
                ['order_code' => $order->code],
            );
        } catch (PaystackException $e) {
            $payment->update(['status' => OrderPayment::STATUS_FAILED, 'failure_reason' => Str::limit($e->getMessage(), 250)]);
            Log::error('Paystack checkout could not start', ['order' => $order->code, 'error' => $e->getMessage()]);

            throw new \DomainException('Mobile money payment could not be started right now. Please wait 2 minutes, then try again.');
        }

        $payment->update(['status' => OrderPayment::STATUS_PENDING, 'response_payload' => ['payment_page' => 'paystack']]);

        return $url;
    }

    /**
     * Ask Paystack about the latest open attempt and confirm the order if it has been paid.
     * Called by the webhook and by the tracking page. Returns true when this call confirmed the order.
     */
    public function reconcile(Order $order): bool
    {
        if ($order->status !== Order::STATUS_AWAITING_PAYMENT) {
            return false;
        }

        $payment = $order->payments()->active()->latest('id')->first();

        if (! $payment) {
            return false;
        }

        try {
            $result = $this->paystack->verify($payment->client_reference);
        } catch (PaystackException $e) {
            Log::warning('Paystack verify failed', ['order' => $order->code, 'error' => $e->getMessage()]);

            return false;
        }

        if ($result['state'] === 'pending') {
            return false;
        }

        if ($result['state'] === 'failed') {
            $payment->update(['status' => OrderPayment::STATUS_FAILED, 'failure_reason' => Str::limit($result['reason'], 250), 'callback_payload' => $result['raw']]);

            return false;
        }

        // Paid. The amount and currency must match the order exactly, or nothing is confirmed.
        $expected = $this->pesewas((float) $order->total);

        if ($result['amount'] !== $expected || strcasecmp((string) $result['currency'], (string) config('paystack.currency', 'GHS')) !== 0) {
            $payment->update(['status' => OrderPayment::STATUS_FAILED, 'failure_reason' => 'Amount or currency did not match the order', 'callback_payload' => $result['raw']]);
            Log::warning('Paystack payment mismatch, order not confirmed', ['order' => $order->code, 'paid' => $result['amount'], 'expected' => $expected]);

            return false;
        }

        $payment->update(['callback_payload' => $result['raw']]);

        $confirmed = $this->orders->confirmOnlinePayment($order->fresh(), $payment->fresh());

        if ($confirmed) {
            $this->sms->received($order->fresh());
        }

        return $confirmed;
    }

    /**
     * The Paystack webhook. The signature is checked first; the payment itself is then confirmed from
     * Paystack's verify answer, so a forged body cannot confirm anything. Unknown references are ignored.
     *
     * @throws \InvalidArgumentException when the signature does not verify
     */
    public function handleWebhook(string $raw, ?string $signatureHeader, ?string $legacyHeader): void
    {
        if (! $this->paystack->verifyWebhookSignature($raw, $signatureHeader, $legacyHeader)) {
            throw new \InvalidArgumentException('Paystack webhook signature did not verify.');
        }

        $payload = json_decode($raw, true);
        $reference = is_array($payload) ? ($payload['data']['reference'] ?? null) : null;

        if (! is_string($reference) || $reference === '') {
            return;
        }

        $payment = OrderPayment::where('client_reference', $reference)->first();

        if ($payment) {
            $this->reconcile($payment->order);
        }
    }

    // ------------------------------------------------------------------ expiry and hand-over

    /**
     * Cancel online orders whose payment was not completed in time, so they never reach the boards.
     * Each one is first checked with Paystack in case the payment went through just now.
     */
    public function expireUnpaid(): int
    {
        $cutoff = now()->subMinutes((int) config('online_orders.payment_window_minutes', 30));

        $stale = Order::where('channel', Order::CHANNEL_ONLINE)
            ->where('status', Order::STATUS_AWAITING_PAYMENT)
            ->where('created_at', '<', $cutoff)
            ->get();

        foreach ($stale as $order) {
            if ($this->reconcile($order)) {
                continue;
            }

            DB::transaction(function () use ($order) {
                $order->payments()->active()->update(['status' => OrderPayment::STATUS_EXPIRED]);

                $order->update([
                    'status' => Order::STATUS_CANCELLED,
                    'cancelled_at' => now(),
                    'cancel_reason' => 'Payment was not completed within '.$this->minutes((int) config('online_orders.payment_window_minutes', 30)).'.',
                ]);
            });
        }

        return $stale->count();
    }

    /** @throws \DomainException */
    public function handOver(Order $order, User $staff): Order
    {
        return $this->orders->handOverOnline($order, $staff);
    }

    // ------------------------------------------------------------------ helpers

    /** Customers have no email, so Paystack gets a placeholder built from their phone. */
    private function payerEmail(Order $order): string
    {
        return ltrim((string) $order->customer_phone, '+').'@'.config('online_orders.email_domain');
    }

    private function pesewas(float $amount): int
    {
        return (int) round($amount * 100);
    }
}
