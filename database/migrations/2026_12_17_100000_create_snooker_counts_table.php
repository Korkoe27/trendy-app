<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The end-of-day snooker coin count: the coins on the table against the coins the bar gave out. One per business day. */
    public function up(): void
    {
        Schema::create('snooker_counts', function (Blueprint $table) {
            $table->id();
            $table->date('business_date')->unique();
            $table->unsignedInteger('expected_coins');
            $table->decimal('expected_amount', 12, 2);
            $table->unsignedInteger('counted_coins');
            // Positive: coins missing (short). Negative: more coins than expected (over).
            $table->integer('difference_coins');
            $table->decimal('difference_amount', 12, 2);
            $table->foreignId('counted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('counted_by_name')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamp('counted_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('snooker_counts');
    }
};
