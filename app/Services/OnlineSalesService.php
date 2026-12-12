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
    /** @return array{orders: int, revenue: float} */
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
        ];
    }
}
