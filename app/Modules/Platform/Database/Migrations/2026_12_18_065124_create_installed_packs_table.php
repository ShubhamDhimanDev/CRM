<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The industry pack chosen at install and the pack version last applied
 * (DES-0006 "Version store"); one pack per install in Phase 1.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('installed_packs', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('version', 20);
            $table->dateTime('applied_at');
            $table->dateTime('last_applied_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('installed_packs');
    }
};
