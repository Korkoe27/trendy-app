<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Order numbers that show when the order was placed and how many came before it that month:
 * ONL-2026-12001 (online, 3-digit count) and ORD-2026-120001 (in-person, 4-digit count).
 * The count restarts every month. Call next() inside the transaction that saves the order, so a
 * refused order does not use up a number.
 */
class OrderCodeService
{
    /**
     * @throws \DomainException when the month's numbers have run out
     */
    public function next(string $prefix, int $width, string $fullMessage): string
    {
        $period = now()->format('Y-m');

        DB::table('order_code_sequences')->insertOrIgnore([
            'prefix' => $prefix,
            'period' => $period,
            'last_number' => 0,
        ]);

        // Locks this month's row so two orders placed at the same moment get different numbers.
        $current = DB::table('order_code_sequences')
            ->where('prefix', $prefix)
            ->where('period', $period)
            ->lockForUpdate()
            ->value('last_number');

        $number = (int) $current + 1;

        if ($number > (10 ** $width) - 1) {
            throw new \DomainException($fullMessage);
        }

        DB::table('order_code_sequences')
            ->where('prefix', $prefix)
            ->where('period', $period)
            ->update(['last_number' => $number]);

        return $prefix.'-'.$period.sprintf('%0'.$width.'d', $number);
    }
}
