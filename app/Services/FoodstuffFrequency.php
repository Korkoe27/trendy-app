<?php

namespace App\Services;

use App\Models\Foodstuff;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * How often the kitchen buys each foodstuff, and what it spends on it, over a period. Reads the
 * foodstuff_purchases ledger (one row per bought shopping-list line).
 *
 * Every foodstuff on the list is returned, including ones not bought in the period (zero purchases),
 * so the page shows the whole picture. A line whose foodstuff was later removed is kept under its
 * own name rather than dropped.
 */
class FoodstuffFrequency
{
    /**
     * @return array{days: int, total_purchases: int, total_spent: float, rows: list<array{foodstuff_id: ?int, name: string, unit: ?string, is_active: bool, purchases: int, spent: float, share: float, times_per_week: float, avg_days_between: ?float, avg_per_purchase: ?float, first_bought: ?string, last_bought: ?string}>}
     */
    public function between(string $start, string $end): array
    {
        $from = Carbon::parse($start)->startOfDay();
        $to = Carbon::parse($end)->startOfDay();
        $days = max(1, (int) $from->diffInDays($to) + 1);
        $weeks = max(1.0, $days / 7);

        // One aggregate per foodstuff (and per removed name). This is the whole frequency query.
        $grouped = DB::table('foodstuff_purchases')
            ->whereBetween('bought_on', [$from->toDateString(), $to->toDateString()])
            ->groupBy('foodstuff_id', 'item_name')
            ->selectRaw('foodstuff_id, item_name, COUNT(*) as purchases, SUM(line_total) as spent, MIN(bought_on) as first_bought, MAX(bought_on) as last_bought')
            ->get();

        // A foodstuff can have been bought under an older name, so fold its rows together by id.
        $totals = [];

        foreach ($grouped as $row) {
            $key = $row->foodstuff_id !== null ? 'f:'.$row->foodstuff_id : 'n:'.$row->item_name;

            $totals[$key] ??= ['purchases' => 0, 'spent' => 0.0, 'first' => null, 'last' => null];
            $totals[$key]['purchases'] += (int) $row->purchases;
            $totals[$key]['spent'] += (float) $row->spent;
            $totals[$key]['first'] = $this->earlier($totals[$key]['first'], $row->first_bought);
            $totals[$key]['last'] = $this->later($totals[$key]['last'], $row->last_bought);
        }

        $totalSpent = array_sum(array_column($totals, 'spent'));
        $totalPurchases = array_sum(array_column($totals, 'purchases'));

        $rows = [];

        foreach (Foodstuff::orderBy('name')->get() as $item) {
            $rows[] = $this->row($item->id, $item->name, $item->unit, (bool) $item->is_active, $totals['f:'.$item->id] ?? null, $totalSpent, $weeks);
            unset($totals['f:'.$item->id]);
        }

        // Lines whose foodstuff has since been deleted: keep them under the name they were bought as.
        foreach ($totals as $key => $total) {
            $rows[] = $this->row(null, substr($key, 2), null, false, $total, $totalSpent, $weeks);
        }

        usort($rows, fn (array $a, array $b) => [$b['purchases'], $a['name']] <=> [$a['purchases'], $b['name']]);

        return [
            'days' => $days,
            'total_purchases' => (int) $totalPurchases,
            'total_spent' => round($totalSpent, 2),
            'rows' => $rows,
        ];
    }

    /** @param  array{purchases: int, spent: float, first: ?string, last: ?string}|null  $total */
    private function row(?int $foodstuffId, string $name, ?string $unit, bool $isActive, ?array $total, float $totalSpent, float $weeks): array
    {
        $purchases = $total['purchases'] ?? 0;
        $spent = $total['spent'] ?? 0.0;

        // Average gap between buys within the period: (last - first) / (purchases - 1).
        $avgDaysBetween = null;

        if ($purchases >= 2 && $total['first'] && $total['last']) {
            $avgDaysBetween = round((strtotime($total['last']) - strtotime($total['first'])) / 86400 / ($purchases - 1), 1);
        }

        return [
            'foodstuff_id' => $foodstuffId,
            'name' => $name,
            'unit' => $unit,
            'is_active' => $isActive,
            'purchases' => $purchases,
            'spent' => round($spent, 2),
            'share' => $totalSpent > 0 ? round($spent / $totalSpent * 100, 1) : 0.0,
            'times_per_week' => round($purchases / $weeks, 2),
            'avg_days_between' => $avgDaysBetween,
            'avg_per_purchase' => $purchases > 0 ? round($spent / $purchases, 2) : null,
            'first_bought' => $total['first'] ?? null,
            'last_bought' => $total['last'] ?? null,
        ];
    }

    private function earlier(?string $a, ?string $b): ?string
    {
        return $a === null || ($b !== null && $b < $a) ? $b : $a;
    }

    private function later(?string $a, ?string $b): ?string
    {
        return $a === null || ($b !== null && $b > $a) ? $b : $a;
    }
}
