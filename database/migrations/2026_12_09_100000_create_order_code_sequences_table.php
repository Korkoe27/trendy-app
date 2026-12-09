<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Running count of orders per month, for the order numbers (ONL-2026-12001, ORD-2026-120001).
 * One row per prefix and month; the count restarts at 1 each month.
 *
 * Additive: a new table, no existing data is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_code_sequences', function (Blueprint $table) {
            $table->string('prefix', 3);
            $table->string('period', 7);
            $table->unsignedInteger('last_number')->default(0);

            $table->primary(['prefix', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_code_sequences');
    }
};
