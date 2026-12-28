<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The vehicles jobs are done with (DES-0022 "Dispatch"). A technician has a
 * usual one; a booking names one only when it differs, or once it is done.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('registration', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('technicians', function (Blueprint $table) {
            $table->foreignId('vehicle_id')->nullable()->after('position')->constrained('vehicles')->restrictOnDelete();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('vehicle_id')->nullable()->after('technician_id')->constrained('vehicles')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vehicle_id');
        });
        Schema::table('technicians', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vehicle_id');
        });
        Schema::dropIfExists('vehicles');
    }
};
