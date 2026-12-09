<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Online ordering from home: orders placed by customers (channel = online), paid by mobile money
 * through Paystack. Additive only: new nullable columns with defaults, one optional image column on
 * products, and a small key/value table for the ordering on/off switch. Existing rows keep
 * channel = counter.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('channel', 20)->default('counter')->index(); // counter | online
            $table->string('fulfilment', 20)->nullable();              // pickup | delivery (online only)
            $table->text('delivery_address')->nullable();
            $table->string('tracking_token', 64)->nullable()->unique(); // secret, in the customer's tracking link
        });

        Schema::table('products', function (Blueprint $table) {
            $table->string('image_path')->nullable();
        });

        Schema::create('app_settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_settings');

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('image_path');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['tracking_token']);
            $table->dropIndex(['channel']);
            $table->dropColumn(['channel', 'fulfilment', 'delivery_address', 'tracking_token']);
        });
    }
};
