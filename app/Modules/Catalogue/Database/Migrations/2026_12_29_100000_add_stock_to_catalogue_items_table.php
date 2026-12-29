<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The quantity on hand of an item (DES-0027). Null means that its stock is not
 * counted. It can be below zero, when more was sold than was counted.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('catalogue_items', function (Blueprint $table) {
            $table->decimal('stock_quantity', 15, 4)->nullable()->after('tax_rate_key');
            $table->decimal('stock_low_at', 15, 4)->nullable()->after('stock_quantity');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('catalogue_items', function (Blueprint $table) {
            $table->dropColumn(['stock_quantity', 'stock_low_at']);
        });
    }
};
