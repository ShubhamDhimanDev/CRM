<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The upgrade steps already run, like the migrations table (DES-0006
 * "`crm:upgrade`"). A fresh install marks every registered step as ran.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('crm_upgrade_steps', function (Blueprint $table) {
            $table->id();
            $table->string('step', 191)->unique();
            $table->string('version', 20);
            $table->dateTime('ran_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('crm_upgrade_steps');
    }
};
