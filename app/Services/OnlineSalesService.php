<?php

namespace App\Services;

use App\Models\Order;
use Carbon\Carbon;

/**
 * Online-order revenue for a business day: online orders paid on that date. Cancelled orders
 * never count. Used by the end-of-day count, which saves the figure with the day's summary.
 */
class OnlineSalesService
{
    /**
     * @return array{orders: int, revenue: float, discounts: float}
     *
     * 'discounts' is what promo codes took off the day's online orders. It is the on-the-house amount
     * at the end-of-day count, because the sales it comes off are counted at their full price.
     */
    public function forDate(Carbon|string $date): array
    {
        $date = Carbon::parse($date)->toDateString();

        $paid = Order::query()
            ->where('channel', Order::CHANNEL_ONLINE)
            ->where('payment_status', Order::PAYMENT_PAID)
            ->where('status', '!=', Order::STATUS_CANCELLED)
            ->whereDate('paid_at', $date);

        return [
            'orders' => (clone $paid)->count(),
            'revenue' => round((float) (clone $paid)->sum('total'), 2),
            'discounts' => round((float) (clone $paid)->sum('discount_amount'), 2),
        ];
    }
}
