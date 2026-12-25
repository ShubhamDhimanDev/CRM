<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The client's own developer app per provider that connects by signing in
 * (DES-0004 I2, "Database schema"). `credentials` holds the encrypted secrets
 * (cast `encrypted:array`); the app stays when its connection is removed.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('integration_apps', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 50)->unique();
            $table->text('credentials');
            $table->json('settings')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('integration_apps');
    }
};
