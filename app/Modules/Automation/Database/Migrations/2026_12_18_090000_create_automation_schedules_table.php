<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per recurring trigger with its next occurrence (DES-0008 N8);
 * `automation:sweep` fires a row when it is due and moves it on with a
 * conditional update, so an occurrence fires once.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('automation_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('trigger', 100)->unique();
            $table->dateTime('next_run_at')->index();
            $table->dateTime('last_run_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('automation_schedules');
    }
};
