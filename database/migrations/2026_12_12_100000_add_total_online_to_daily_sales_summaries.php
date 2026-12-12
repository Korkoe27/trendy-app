<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Online orders paid on the day, worked out from the orders and saved with the stock count.
 * It is not typed in and is not part of the cash/MoMo/Hubtel total: online money is paid to the
 * payment provider, not into the till.
 *
 * Additive: one column with a default of 0; existing rows keep 0.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_sales_summaries', function (Blueprint $table) {
            $table->float('total_online')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('daily_sales_summaries', function (Blueprint $table) {
            $table->dropColumn('total_online');
        });
    }
};
