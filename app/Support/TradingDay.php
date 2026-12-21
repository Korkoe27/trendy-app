<?php

namespace App\Support;

use App\Services\PriceService;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Which business day a sale or an online payment is recorded on, for the stock count and its reports.
 *
 *  - A day runs from pricing.day_ends_at (03:00) to 03:00 the next morning, so everything sold or paid
 *    between Sunday 15:00 and Monday 03:00 belongs to Sunday's record, never to two records.
 *  - The pub does not work on the closed days (pricing.closed_days, Monday by default). Money that comes
 *    in on a closed day (online orders and their food) rolls forward into the next open day's record:
 *    Monday 03:00 to Tuesday 03:00 all goes to Tuesday.
 *
 * Every place that totals online funds, online food, promo discounts or order statistics for a day uses
 * this one class, so the Inventory records, Analytics and the exports always tally.
 */
class TradingDay
{
    /** @return list<int> ISO weekdays (1 = Monday ... 7 = Sunday) the pub is closed */
    public static function closedDays(): array
    {
        return array_map('intval', (array) config('pricing.closed_days', [1]));
    }

    public static function isClosed(CarbonInterface|string $date): bool
    {
        return in_array((int) Carbon::parse($date)->format('N'), self::closedDays(), true);
    }

    /** The first open day on or after the date. */
    public static function nextOpen(CarbonInterface|string $date): Carbon
    {
        $day = Carbon::parse($date)->startOfDay();

        for ($i = 0; $i < 7 && self::isClosed($day); $i++) {
            $day->addDay();
        }

        return $day;
    }

    /** The last open day on or before the date. */
    public static function previousOpen(CarbonInterface|string $date): Carbon
    {
        $day = Carbon::parse($date)->startOfDay();

        for ($i = 0; $i < 7 && self::isClosed($day); $i++) {
            $day->subDay();
        }

        return $day;
    }

    /** The record a moment in time is booked to: its business day, rolled forward past closed days. */
    public static function forInstant(?CarbonInterface $at = null): Carbon
    {
        return self::nextOpen(app(PriceService::class)->businessDate($at));
    }

    /**
     * The moments [from, to) whose money belongs to the records from $startDate to $endDate. An open day
     * starts at 03:00 and also takes in the closed days right before it, so Tuesday starts on Monday 03:00.
     * A range that holds only closed days is empty (its money rolls into the next open day).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function window(string $startDate, string $endDate): array
    {
        [$hour, $minute] = array_map('intval', explode(':', (string) config('pricing.day_ends_at', '03:00')) + [0, 0]);

        $first = self::nextOpen($startDate);
        $last = self::previousOpen($endDate);

        if ($first->gt($last)) {
            $empty = Carbon::parse($startDate)->startOfDay()->setTime($hour, $minute);

            return [$empty, $empty->copy()];
        }

        // The closed days right before the first open day roll into it, whatever range was asked for.
        $from = $first->copy();

        for ($i = 0; $i < 6 && self::isClosed($from->copy()->subDay()); $i++) {
            $from->subDay();
        }

        return [
            $from->setTime($hour, $minute),
            $last->copy()->addDay()->setTime($hour, $minute),
        ];
    }
}
