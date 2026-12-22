<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The postcodes and localities a service area covers (DES-0007 "Leads"). Rows
 * are configuration, replaced as a set by the admin, so they go with their
 * area. Postcodes are stored trimmed and upper-cased, localities trimmed and
 * lower-cased (ADR-0007 matching rule).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('service_area_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_area_id')->index()->constrained('service_areas')->cascadeOnDelete();
            $table->string('postcode', 20)->nullable()->index();
            $table->string('locality_normalized', 100)->nullable()->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_area_locations');
    }
};
