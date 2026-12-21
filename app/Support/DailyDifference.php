<?php

namespace App\Support;

/**
 * The one rule for a day's collection difference, so Debt Payments, Analytics, the Excel export,
 * the Dashboard and the Inventory screens always agree.
 *
 *   collected       = cash + momo + hubtel + online              (the revenue the app records, `total_money`)
 *   expected amount = drink sales + snooker sales + food sales   (food is in-person and online together)
 *   expected        = expected amount - on the house             (promo discounts: money that was never owed)
 *   difference      = collected - expected                       (negative = money missing)
 *
 * Drinks come from the stock count, snooker from the coins the bar gave out and food from the food
 * orders, so none of them is typed. Online orders are paid through Paystack and are added to the
 * collected money; their food is already in the day's food sales.
 */
class DailyDifference
{
    /** The collected money as SQL, for queries that add up many days. Mirrors collected(). */
    public const COLLECTED_SQL = 'total_cash + total_momo + total_hubtel + COALESCE(total_online, 0)';

    /** The expected amount as SQL, for queries that add up many days. Mirrors expectedAmount(). */
    public const EXPECTED_AMOUNT_SQL = 'drinks_total + COALESCE(food_total, 0) + COALESCE(snooker, 0)';

    /**
     * Drink sales plus snooker sales plus food sales (in-person and online): what the app says the day
     * sold, before promo discounts.
     *
     * @param  object|array  $row  a daily_sales_summaries row
     */
    public static function expectedAmount($row): float
    {
        return (float) data_get($row, 'drinks_total', 0)
            + (float) data_get($row, 'snooker', 0)
            + (float) data_get($row, 'food_total', 0);
    }

    /**
     * What the day should have brought in: the expected amount less the promo discounts given.
     *
     * @param  object|array  $row
     */
    public static function expected($row): float
    {
        return self::expectedAmount($row) - (float) data_get($row, 'on_the_house', 0);
    }

    /**
     * The revenue the app records for the day: what was counted in cash, momo and Hubtel, plus the
     * online orders paid through Paystack.
     *
     * @param  object|array  $row
     */
    public static function collected($row): float
    {
        return (float) data_get($row, 'total_cash', 0)
            + (float) data_get($row, 'total_momo', 0)
            + (float) data_get($row, 'total_hubtel', 0)
            + (float) data_get($row, 'total_online', 0);
    }

    /** @param  object|array  $row */
    public static function difference($row): float
    {
        return self::collected($row) - self::expected($row);
    }
}
