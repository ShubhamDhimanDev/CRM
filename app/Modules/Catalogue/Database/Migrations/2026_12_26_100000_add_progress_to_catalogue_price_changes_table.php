<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How far a bulk price change is and why it stopped (DES-0009 "Catalogue",
 * TASK-0095): `total_count` items were found when it started,
 * `processed_count` are done, and `item_count` of those got another price.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('catalogue_price_changes', function (Blueprint $table) {
            $table->unsignedInteger('total_count')->default(0)->after('processed_until_id');
            $table->unsignedInteger('processed_count')->default(0)->after('total_count');
            $table->string('failure_reason')->nullable()->after('item_count');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('catalogue_price_changes', function (Blueprint $table) {
            $table->dropColumn(['total_count', 'processed_count', 'failure_reason']);
        });
    }
};
