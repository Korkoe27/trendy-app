<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product pictures are kept in the database (resized WebP bytes), so they survive deploys and need
 * no file storage. image_path stays for pictures uploaded before this.
 *
 * Additive: two nullable columns, no existing data changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->binary('image_data')->nullable();
            $table->string('image_mime', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['image_data', 'image_mime']);
        });
    }
};
