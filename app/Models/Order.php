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

    public function scopeVisibleTo($query, ?User $user)
    {
        if (self::seesAll($user)) {
            return $query;
        }

        return $user ? $query->where('taken_by', $user->id) : $query->whereRaw('1 = 0');
    }

    public function canBeSeenBy(?User $user): bool
    {
        return self::seesAll($user)
            || ($user && $this->taken_by !== null && (int) $this->taken_by === (int) $user->id);
    }

    public function scopeUnpaid($query)
    {
        return $query->where('payment_status', self::PAYMENT_UNPAID)->open();
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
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
