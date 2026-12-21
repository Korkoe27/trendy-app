<?php

use App\Services\FoodSalesService;
use App\Support\TradingDay;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Food ordered on a closed day (Monday) was stamped with that Monday, a day that is never counted. It now
 * belongs to the next open day, like the online funds do. Move the old ones and refresh any saved day that
 * receives them.
 */
return new class extends Migration
{
    public function up(): void
    {
        $moved = [];

        DB::table('food_orders')->select('business_date')->distinct()->pluck('business_date')->each(function ($date) use (&$moved) {
            if (! TradingDay::isClosed($date)) {
                return;
            }

            $open = TradingDay::nextOpen($date)->toDateString();

            DB::table('food_orders')->whereDate('business_date', $date)->update(['business_date' => $open]);
            $moved[$open] = true;
        });

        foreach (array_keys($moved) as $date) {
            app(FoodSalesService::class)->refreshSavedDay($date);
        }
    }

    public function down(): void
    {
        // The original closed-day dates are not kept; nothing to restore.
    }
};
