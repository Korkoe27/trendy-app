<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A ledger of what the kitchen bought, one row per shopping list line, written when the list is
 * marked as bought. It is what the foodstuff purchase frequency and spend are computed from, so it
 * keeps its own copy of the name, price and date even if the foodstuff or the list changes later.
 *
 * Additive: a new table. The up() also copies lists that were already bought before this existed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('foodstuff_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('foodstuff_id')->nullable()->constrained('foodstuff')->nullOnDelete();
            $table->foreignId('shopping_list_id')->constrained('shopping_lists')->cascadeOnDelete();

            $table->string('item_name');
            $table->string('unit', 30)->nullable();
            $table->decimal('quantity', 10, 2)->nullable(); // null = priced as the item as a whole
            $table->decimal('cost', 10, 2);                 // price of one unit (or of the item as a whole)
            $table->decimal('line_total', 12, 2);
            $table->string('supplier')->nullable();
            $table->string('payment_method')->nullable();

            $table->date('bought_on');
            $table->timestamp('bought_at')->nullable();

            $table->timestamps();

            $table->index(['foodstuff_id', 'bought_on']);
            $table->index('bought_on');
        });

        // Lists bought before this ledger existed: copy their lines in, so the frequency is complete.
        DB::statement(<<<'SQL'
            INSERT INTO foodstuff_purchases
                (foodstuff_id, shopping_list_id, item_name, unit, quantity, cost, line_total, supplier, payment_method, bought_on, bought_at, created_at, updated_at)
            SELECT i.foodstuff_id, i.shopping_list_id, i.item_name, i.unit, i.quantity, i.cost, i.line_total,
                   l.supplier, l.payment_method, DATE(l.bought_at), l.bought_at, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            FROM shopping_list_items i
            JOIN shopping_lists l ON l.id = i.shopping_list_id
            WHERE l.status = 'bought' AND l.bought_at IS NOT NULL
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('foodstuff_purchases');
    }
};
