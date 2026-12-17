<?php

namespace App\Services;

use App\Models\DailySalesSummary;
use App\Models\FoodOrder;
use App\Models\FoodSales;
use App\Models\OrderItem;
use App\Models\User;
use Carbon\Carbon;

/**
 * Food revenue for a business day, read from the food orders (cancelled ones never count). The
 * end-of-day stock count shows it in the food section and saves a summary row in food_sales.
 */
class FoodSalesService
{
    /**
     * @return array{orders: int, items: int, revenue: float, cancelled: int, unfinished: int, breakdown: list<array{name: string, quantity: int, amount: float}>}
     */
    public function forDate(Carbon|string $date): array
    {
        $date = Carbon::parse($date)->toDateString();

        $orders = FoodOrder::whereDate('business_date', $date)->get(['id', 'status', 'total', 'items_count']);
        $counted = $orders->where('status', '!=', FoodOrder::STATUS_CANCELLED);

        $breakdown = OrderItem::query()
            ->whereIn('order_items.food_order_id', $counted->pluck('id'))
            ->selectRaw('order_items.product_name, SUM(order_items.quantity) as quantity, SUM(order_items.line_total) as amount')
            ->groupBy('order_items.product_name')
            ->orderByRaw('amount DESC')
            ->get()
            ->map(fn ($row) => ['name' => $row->product_name, 'quantity' => (int) $row->quantity, 'amount' => round((float) $row->amount, 2)])
            ->all();

        return [
            'orders' => $counted->count(),
            'items' => (int) $counted->sum('items_count'),
            'revenue' => round((float) $counted->sum('total'), 2),
            'cancelled' => $orders->where('status', FoodOrder::STATUS_CANCELLED)->count(),
            // Food the kitchen has not finished, or the waiter has not picked up yet.
            'unfinished' => $orders->whereIn('status', [FoodOrder::STATUS_PENDING, FoodOrder::STATUS_READY])->count(),
            'breakdown' => $breakdown,
        ];
    }

    public function recordedOn(Carbon|string $date): bool
    {
        return FoodSales::whereDate('sales_date', Carbon::parse($date)->toDateString())->exists();
    }

    /** Save (or refresh) the day's summary. Called when the stock count for the day is submitted or corrected. */
    public function record(Carbon|string $date, ?User $by = null): FoodSales
    {
        $date = Carbon::parse($date)->toDateString();
        $day = $this->forDate($date);

        return FoodSales::updateOrCreate(['sales_date' => $date], [
            ...$this->summaryValues($day),
            'recorded_by' => $by?->id,
            'recorded_at' => now(),
        ]);
    }

    /**
     * Online food is paid after the food may already be counted (payment comes in later, by the webhook or
     * the tracking page). Once a day's food is saved, its saved figures are brought up to date, so the
     * saved day and Analytics match the food orders. A day that was never counted is left alone: its
     * count reads the food orders when it is saved.
     */
    public function refreshSavedDay(Carbon|string $date): void
    {
        $date = Carbon::parse($date)->toDateString();
        $saved = FoodSales::whereDate('sales_date', $date)->first();

        if (! $saved) {
            return;
        }

        $day = $this->forDate($date);

        $saved->update($this->summaryValues($day));

        DailySalesSummary::whereDate('sales_date', $date)->update(['food_total' => $day['revenue']]);
    }

    /** @return array<string, mixed> */
    private function summaryValues(array $day): array
    {
        return [
            'orders_count' => $day['orders'],
            'items_count' => $day['items'],
            'revenue' => $day['revenue'],
            'cancelled_count' => $day['cancelled'],
            'breakdown' => $day['breakdown'],
        ];
    }
}
