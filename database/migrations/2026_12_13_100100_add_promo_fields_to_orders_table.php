<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // The discount is a snapshot taken when the order is placed, so later changes to a code never change it.
            $table->decimal('subtotal', 12, 2)->nullable()->after('total');
            $table->foreignId('promo_code_id')->nullable()->after('subtotal')->constrained('promo_codes')->nullOnDelete();
            $table->string('promo_code', 20)->nullable()->after('promo_code_id');
            $table->decimal('discount_percent', 5, 2)->nullable()->after('promo_code');
            $table->decimal('discount_amount', 12, 2)->default(0)->after('discount_percent');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('promo_code_id');
            $table->dropColumn(['subtotal', 'promo_code', 'discount_percent', 'discount_amount']);
        });
    }
};
