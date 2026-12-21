<?php

namespace App\Services;

use App\Models\DailySalesSummary;
use App\Models\FoodOrder;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\TradingDay;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Where the money came from, split by channel, for the Analytics page.
 *
 * In-person = drinks (the end-of-day stock count) and food (food orders taken in person).
 * Online = paid online orders that were not cancelled, with their food and drinks.
 *
 * Total revenue = in-person drinks + in-person food + online. Online food orders are also saved in
 * the recorded food figure, so online food is taken out of it before the online orders are added.
 * Online orders are counted by the day they were paid, the same way the stock count's Online Orders
 * box counts them, so the days add up to the period.
 */
class SalesChannelStatistics
{
    public function __construct(private OrderStatistics $orders) {}

    /**
     * @return array<string, float|int|null>
     */
    public function split(string $startDate, string $endDate): array
    {
        return $this->build($startDate, $endDate, $this->paidOnline($startDate, $endDate));
    }

    /**
     * The food sold in a range, in person and online, each counted once. The food saved with a counted
     * day already holds that day's online food, so the online food of the counted days comes off it
     * before the online food of every day is added. A day not counted yet still shows its online food.
     *
     * @return array{in_person: float, online: float, total: float}
     */
    public function food(string $startDate, string $endDate): array
    {
        $recorded = (float) DailySalesSummary::query()->whereBetween('sales_date', [$startDate, $endDate])->sum('food_total');
        $online = $this->onlineFood($startDate, $endDate);
        $inPerson = $recorded - $this->onlineFood($startDate, $endDate, recordedOnly: true);

        return [
            'in_person' => $this->money($inPerson),
            'online' => $this->money($online),
            'total' => $this->money($inPerson + $online),
        ];
    }

    /**
     * The same food split, one row per day in the range that has food, in person or online.
     *
     * @return array<string, array{in_person: float, online: float, total: float}> keyed by date
     */
    public function foodDaily(string $startDate, string $endDate): array
    {
        $recorded = DailySalesSummary::query()
            ->whereBetween('sales_date', [$startDate, $endDate])
            ->get(['sales_date', 'food_total'])
            ->groupBy(fn ($row) => Carbon::parse($row->sales_date)->toDateString());

        $onlineByDay = $this->onlineFoodByDay($startDate, $endDate);
        $rows = [];

        foreach (CarbonPeriod::create($startDate, $endDate) as $day) {
            $date = $day->toDateString();
            $counted = $recorded->get($date, collect());
            $online = (float) ($onlineByDay[$date] ?? 0);

            // Only a counted day's saved food holds its online food, so only then does it come off.
            $inPerson = (float) $counted->sum('food_total') - ($counted->isNotEmpty() ? $online : 0.0);

            if ($counted->isEmpty() && $online == 0.0) {
                continue;
            }

            $rows[$date] = [
                'in_person' => $this->money($inPerson),
                'online' => $this->money($online),
                'total' => $this->money($inPerson + $online),
            ];
        }

        return $rows;
    }

    /**
     * Everything the Analytics page shows for the channels: the split, the online detail and the
     * day-by-day figures. The split and the detail use the same paid online orders.
     *
     * @return array{split: array<string, float|int|null>, online: array<string, mixed>, daily: list<array<string, float|int|string>>}
     */
    public function report(string $startDate, string $endDate): array
    {
        $paid = $this->paidOnline($startDate, $endDate);

        return [
            'split' => $this->build($startDate, $endDate, $paid),
            'online' => $this->onlineDetail($startDate, $endDate, $paid),
            'daily' => $this->daily($startDate, $endDate, $paid),
        ];
    }

    /**
     * @param  array<string, float|int|null>  $split
     * @param  array<string, mixed>  $online
     * @return list<string>
     */
    public function highlights(array $split, array $online): array
    {
        $lines = [];

        if ($split['total'] > 0) {
            $lines[] = sprintf(
                'Online sales made up %s%% of total revenue (GH₵ %s of GH₵ %s).',
                number_format((float) $split['online_share'], 1),
                number_format((float) $split['online'], 2),
                number_format((float) $split['total'], 2),
            );
        }

        if ($split['online_orders'] > 0 && $split['in_person_orders'] > 0) {
            $lines[] = sprintf(
                'For every online order there were %s in-person orders.',
                number_format((float) $split['in_person_per_online'], 1),
            );
        }

        if ($split['online_orders'] > 0) {
            $busiest = collect($online['by_hour'])->sortByDesc('orders')->first();

            if ($busiest && $busiest['orders'] > 0) {
                $lines[] = sprintf('Busiest online hour: %02d:00 to %02d:00 (%d orders).', $busiest['hour'], ($busiest['hour'] + 1) % 24, $busiest['orders']);
            }

            $bestDay = collect($online['daily_online'] ?? [])->sortByDesc('revenue')->first();

            if ($bestDay && $bestDay['revenue'] > 0) {
                $lines[] = sprintf('Best online day: %s (GH₵ %s, %d orders).', Carbon::parse($bestDay['date'])->format('D j M'), number_format((float) $bestDay['revenue'], 2), $bestDay['orders']);
            }

            if (! empty($online['top_products'])) {
                $top = $online['top_products'][0];
                $lines[] = sprintf('Top online item: %s (%d sold).', $top['name'], $top['quantity']);
            }

            if ($online['repeat_customers'] > 0 || $online['customers'] > 0) {
                $lines[] = sprintf('%d of %d online customers ordered more than once.', $online['repeat_customers'], $online['customers']);
            }
        }

        if ($online['started'] > 0 && $online['abandoned'] > 0) {
            $lines[] = sprintf('%d of %d online checkouts were never paid and were cancelled.', $online['abandoned'], $online['started']);
        }

        return $lines;
    }

    /**
     * @param  Collection<int, Order>  $paid
     * @return array<string, float|int|null>
     */
    private function build(string $startDate, string $endDate, Collection $paid): array
    {
        $summaries = fn (): Builder => DailySalesSummary::query()->whereBetween('sales_date', [$startDate, $endDate]);

        $drinks = (float) $summaries()->sum('drinks_total');
        $food = $this->food($startDate, $endDate);
        $onlineFood = $food['online'];
        $foodInPerson = $food['in_person'];
        $inPerson = $drinks + $foodInPerson;
        $online = (float) $paid->sum('total');
        $total = $inPerson + $online;

        [$from, $to] = $this->orders->window($startDate, $endDate);

        $inPersonOrders = Order::query()
            ->where('channel', Order::CHANNEL_COUNTER)
            ->where('status', '!=', Order::STATUS_CANCELLED)
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $to)
            ->count();

        $onlineOrders = $paid->count();

        return [
            'drinks_in_person' => $this->money($drinks),
            'food_in_person' => $this->money($foodInPerson),
            'in_person' => $this->money($inPerson),
            'online_food' => $this->money($onlineFood),
            'online_drinks' => $this->money($online - $onlineFood),
            'online' => $this->money($online),
            'total' => $this->money($total),
            'online_share' => $total > 0 ? round($online / $total * 100, 1) : 0.0,
            'in_person_share' => $total > 0 ? round($inPerson / $total * 100, 1) : 0.0,
            'online_orders' => $onlineOrders,
            'in_person_orders' => $inPersonOrders,
            'average_online_order' => $onlineOrders > 0 ? $this->money($online / $onlineOrders) : 0.0,
            'in_person_per_online' => $onlineOrders > 0 ? round($inPersonOrders / $onlineOrders, 1) : null,
        ];
    }

    /**
     * Paid online orders that were not cancelled, by the time they were paid.
     *
     * @return Collection<int, Order>
     */
    private function paidOnline(string $startDate, string $endDate): Collection
    {
        return Order::query()
            ->where('channel', Order::CHANNEL_ONLINE)
            ->where('payment_status', Order::PAYMENT_PAID)
            ->where('status', '!=', Order::STATUS_CANCELLED)
            ->where('paid_at', '>=', $this->orders->window($startDate, $endDate)[0])
            ->where('paid_at', '<', $this->orders->window($startDate, $endDate)[1])
            ->get(['id', 'total', 'paid_at', 'fulfilment', 'customer_phone']);
    }

    /**
     * The food part of the online orders: what the kitchen made for them, by the day it was made.
     * With $recordedOnly, only the days whose food was counted (a daily summary exists): that is
     * the online food already inside the recorded food figure, which must come off it.
     */
    private function onlineFood(string $startDate, string $endDate, bool $recordedOnly = false): float
    {
        $query = $this->onlineFoodQuery($startDate, $endDate);

        if ($recordedOnly) {
            $query->whereIn('food_orders.business_date', $this->recordedDays($startDate, $endDate));
        }

        return round((float) $query->sum('food_orders.total'), 2);
    }

    /** @return list<string> the days that have a daily summary (their food is counted) */
    private function recordedDays(string $startDate, string $endDate): array
    {
        return DailySalesSummary::query()
            ->whereBetween('sales_date', [$startDate, $endDate])
            ->distinct()
            ->pluck('sales_date')
            ->map(fn ($day) => Carbon::parse($day)->toDateString())
            ->all();
    }

    private function onlineFoodQuery(string $startDate, string $endDate)
    {
        return FoodOrder::query()
            ->join('orders', 'orders.id', '=', 'food_orders.order_id')
            ->where('orders.channel', Order::CHANNEL_ONLINE)
            ->where('orders.status', '!=', Order::STATUS_CANCELLED)
            ->where('food_orders.status', '!=', FoodOrder::STATUS_CANCELLED)
            ->whereBetween('food_orders.business_date', [$startDate, $endDate]);
    }

    /**
     * @param  Collection<int, Order>  $paid
     * @return array<string, mixed>
     */
    private function onlineDetail(string $startDate, string $endDate, Collection $paid): array
    {
        $fulfilment = ['pickup' => ['orders' => 0, 'revenue' => 0.0], 'delivery' => ['orders' => 0, 'revenue' => 0.0]];

        foreach ($paid as $order) {
            $key = $order->fulfilment === 'delivery' ? 'delivery' : 'pickup';
            $fulfilment[$key]['orders']++;
            $fulfilment[$key]['revenue'] += (float) $order->total;
        }

        $fulfilment = array_map(fn (array $row) => ['orders' => $row['orders'], 'revenue' => $this->money($row['revenue'])], $fulfilment);

        $perPhone = $paid->countBy(fn (Order $order) => $order->customer_phone);
        $customers = $perPhone->count();
        $repeat = $perPhone->filter(fn (int $orders) => $orders >= 2)->count();

        $byHour = [];
        for ($hour = 0; $hour < 24; $hour++) {
            $byHour[$hour] = ['hour' => $hour, 'orders' => 0, 'revenue' => 0.0];
        }
        foreach ($paid as $order) {
            $byHour[$order->paid_at->hour]['orders']++;
            $byHour[$order->paid_at->hour]['revenue'] += (float) $order->total;
        }
        $byHour = array_map(fn (array $row) => [...$row, 'revenue' => $this->money($row['revenue'])], array_values($byHour));

        // Checkouts started in the period (by when they were placed), and how many of them were paid.
        $funnel = Order::query()
            ->where('channel', Order::CHANNEL_ONLINE)
            ->where('created_at', '>=', $this->orders->window($startDate, $endDate)[0])
            ->where('created_at', '<', $this->orders->window($startDate, $endDate)[1])
            ->selectRaw(
                'COUNT(*) as started,
                 SUM(CASE WHEN payment_status = ? THEN 1 ELSE 0 END) as paid,
                 SUM(CASE WHEN status = ? AND payment_status = ? THEN 1 ELSE 0 END) as abandoned',
                [Order::PAYMENT_PAID, Order::STATUS_CANCELLED, Order::PAYMENT_UNPAID],
            )
            ->first();

        $started = (int) ($funnel->started ?? 0);

        $topProducts = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.channel', Order::CHANNEL_ONLINE)
            ->where('orders.payment_status', Order::PAYMENT_PAID)
            ->where('orders.status', '!=', Order::STATUS_CANCELLED)
            ->where('orders.paid_at', '>=', $this->orders->window($startDate, $endDate)[0])
            ->where('orders.paid_at', '<', $this->orders->window($startDate, $endDate)[1])
            ->groupBy('order_items.product_name', 'order_items.station')
            ->selectRaw('order_items.product_name as name, order_items.station, SUM(order_items.quantity) as quantity, SUM(order_items.line_total) as revenue')
            ->orderByDesc('revenue')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name,
                'station' => $row->station === OrderItem::STATION_KITCHEN ? 'food' : 'drinks',
                'quantity' => (int) $row->quantity,
                'revenue' => $this->money((float) $row->revenue),
            ])
            ->all();

        return [
            'orders' => $paid->count(),
            'average_order' => $paid->count() > 0 ? $this->money((float) $paid->sum('total') / $paid->count()) : 0.0,
            'started' => $started,
            'paid_started' => (int) ($funnel->paid ?? 0),
            'abandoned' => (int) ($funnel->abandoned ?? 0),
            'paid_rate' => $started > 0 ? round(((int) ($funnel->paid ?? 0)) / $started * 100, 1) : 0.0,
            'pickup' => $fulfilment['pickup'],
            'delivery' => $fulfilment['delivery'],
            'customers' => $customers,
            'repeat_customers' => $repeat,
            'repeat_rate' => $customers > 0 ? round($repeat / $customers * 100, 1) : 0.0,
            'by_hour' => $byHour,
            'daily_online' => $this->onlineByDay($paid)->all(),
            'top_products' => $topProducts,
        ];
    }

    /**
     * @param  Collection<int, Order>  $paid
     * @return Collection<int, array{date: string, orders: int, revenue: float}>
     */
    private function onlineByDay(Collection $paid): Collection
    {
        return $paid
            ->groupBy(fn (Order $order) => TradingDay::forInstant($order->paid_at)->toDateString())
            ->map(fn (Collection $group, string $date) => [
                'date' => $date,
                'orders' => $group->count(),
                'revenue' => $this->money((float) $group->sum('total')),
            ])
            ->sortKeys()
            ->values();
    }

    /**
     * One row per day in the range: in-person (drinks and food, without the online food) and online.
     *
     * @param  Collection<int, Order>  $paid
     * @return list<array{date: string, in_person: float, online: float, online_orders: int}>
     */
    private function daily(string $startDate, string $endDate, Collection $paid): array
    {
        $summaries = DailySalesSummary::query()
            ->whereBetween('sales_date', [$startDate, $endDate])
            ->get(['sales_date', 'drinks_total', 'food_total'])
            ->groupBy(fn ($row) => Carbon::parse($row->sales_date)->toDateString());

        $onlineFoodByDay = $this->onlineFoodByDay($startDate, $endDate);

        $onlineByDay = $this->onlineByDay($paid)->keyBy('date');

        $rows = [];

        foreach (CarbonPeriod::create($startDate, $endDate) as $day) {
            $date = $day->toDateString();
            $recorded = $summaries->get($date, collect());

            // Only a counted day's recorded food holds its online food, so only then does it come off.
            $inPerson = (float) $recorded->sum('drinks_total')
                + (float) $recorded->sum('food_total')
                - ($recorded->isNotEmpty() ? (float) ($onlineFoodByDay[$date] ?? 0) : 0.0);

            $rows[] = [
                'date' => $date,
                'in_person' => $this->money($inPerson),
                'online' => $onlineByDay[$date]['revenue'] ?? 0.0,
                'online_orders' => $onlineByDay[$date]['orders'] ?? 0,
            ];
        }

        return $rows;
    }

    /** @return array<string, float> the online food of each day, by the day the kitchen made it */
    private function onlineFoodByDay(string $startDate, string $endDate): array
    {
        return $this->onlineFoodQuery($startDate, $endDate)
            ->selectRaw('food_orders.business_date as day, SUM(food_orders.total) as amount')
            ->groupBy('food_orders.business_date')
            ->get()
            ->mapWithKeys(fn ($row) => [Carbon::parse($row->day)->toDateString() => (float) $row->amount])
            ->all();
    }

    private function money(float $amount): float
    {
        return round($amount, 2);
    }
}
