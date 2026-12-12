<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_READY = 'ready';

    public const STATUS_SERVED = 'served';

    public const STATUS_CLOSED = 'closed';

    public const STATUS_CANCELLED = 'cancelled';

    /** An online order waiting for its mobile-money payment. Not on any board until it is paid. */
    public const STATUS_AWAITING_PAYMENT = 'awaiting_payment';

    public const CHANNEL_COUNTER = 'counter';

    public const CHANNEL_ONLINE = 'online';

    /** Orders still on the board (not finished). */
    public const OPEN_STATUSES = [self::STATUS_PENDING, self::STATUS_READY, self::STATUS_SERVED];

    public const PAYMENT_UNPAID = 'unpaid';

    public const PAYMENT_PAID = 'paid';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2',
            'ready_at' => 'datetime',
            'served_at' => 'datetime',
            'paid_at' => 'datetime',
            'closed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** The price once this order's promo discount is taken off (the same amount when there is none). */
    public function priceAfterDiscount(float $amount): float
    {
        $percent = (float) ($this->discount_percent ?? 0);

        return $percent > 0 ? round($amount * (100 - $percent) / 100, 2) : round($amount, 2);
    }

    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }

    public function foodOrders(): HasMany
    {
        return $this->hasMany(FoodOrder::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class);
    }

    public function takenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by');
    }

    public function scopeOpen($query)
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    /**
     * Waiters only see the orders they took. Admins and managers (order_debts, modify) and the
     * bartender (orders, modify: prepares every order) see all of them.
     */
    public static function seesAll(?User $user): bool
    {
        return (bool) ($user?->hasPermission('modify', 'order_debts') || $user?->hasPermission('modify', 'orders'));
    }

    /**
     * Online orders go only to the bartender (orders, modify), order admins (order_debts, modify)
     * and kitchen staff (kitchen, view). Everyone else, waiters included, never sees them.
     */
    public static function canSeeOnline(?User $user): bool
    {
        return (bool) ($user?->hasPermission('modify', 'orders')
            || $user?->hasPermission('modify', 'order_debts')
            || $user?->hasPermission('view', 'kitchen'));
    }

    /**
     * In-person orders: admins, managers and the bartender see all; a waiter sees the ones they took.
     * Online orders: see canSeeOnline().
     */
    public function scopeVisibleTo($query, ?User $user)
    {
        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function ($q) use ($user) {
            $q->where(function ($counter) use ($user) {
                $counter->where('channel', '!=', self::CHANNEL_ONLINE);

                if (! self::seesAll($user)) {
                    $counter->where('taken_by', $user->id);
                }
            });

            if (self::canSeeOnline($user)) {
                $q->orWhere('channel', self::CHANNEL_ONLINE);
            }
        });
    }

    public function canBeSeenBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($this->isOnline()) {
            return self::canSeeOnline($user);
        }

        return self::seesAll($user)
            || ($this->taken_by !== null && (int) $this->taken_by === (int) $user->id);
    }

    public function scopeUnpaid($query)
    {
        return $query->where('payment_status', self::PAYMENT_UNPAID)->open();
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function isOnline(): bool
    {
        return $this->channel === self::CHANNEL_ONLINE;
    }

    public function isPaid(): bool
    {
        return $this->payment_status === self::PAYMENT_PAID;
    }

    /**
     * Cash never changes hands through a waiter's close: only admins and managers (order_debts,
     * modify) may settle a tab with cash. Waiters close their own tabs with mobile money.
     */
    public static function canTakeCash(?User $user): bool
    {
        return (bool) $user?->hasPermission('modify', 'order_debts');
    }

    /**
     * Who may add items to, edit and close this order: anyone who can settle tabs on behalf of
     * others (admins and managers: order_debts, modify), or the waiter who created the order.
     */
    /**
     * Who may change what is on this order (add, remove or change items): everyone who manages it,
     * plus the bartender (orders, modify) while it is still waiting to be prepared, so a customer
     * who changes their mind can be accommodated. Closing stays with canBeManagedBy.
     */
    public function canBeEditedBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $this->canBeManagedBy($user)
            || ($this->status === self::STATUS_PENDING && $user->hasPermission('modify', 'orders'));
    }

    /**
     * Who may put more items on this order or change them: everyone who may edit it, and the person
     * who took it as long as they still hold an ordering right (food or drinks). That last part is
     * what lets someone who only orders food, such as the bartender, add to their own tab even
     * though they cannot serve or close it.
     */
    public function canAddItemsBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $this->canBeEditedBy($user)
            || ($this->taken_by !== null
                && (int) $this->taken_by === (int) $user->id
                && ($user->hasPermission('create', 'food_orders') || $user->hasPermission('create', 'drink_orders')));
    }

    public function canBeManagedBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->hasPermission('modify', 'order_debts')) {
            return true;
        }

        return $this->taken_by !== null
            && (int) $this->taken_by === (int) $user->id
            && $user->hasPermission('create', 'orders');
    }
}
