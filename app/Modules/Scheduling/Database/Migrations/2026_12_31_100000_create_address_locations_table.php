<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where addresses are on the map, so the map service is asked once for each
 * (DES-0041). Holds no address, only its hash, and is emptied by age.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('address_locations', function (Blueprint $table) {
            $table->id();
            $table->char('address_hash', 64)->unique();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->boolean('is_exact')->default(false);
            $table->dateTime('located_at')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('address_locations');
    }
};
