<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every `crm:install` and `crm:upgrade` run (DES-0006 "Version store"). The
 * installed version is the `version` of the latest `completed` row.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('crm_releases', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->string('version', 20);
            $table->string('from_version', 20)->nullable();
            $table->string('status', 20);
            $table->json('answers')->nullable();
            $table->string('error', 1000)->nullable();
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();

            $table->index(['status', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('crm_releases');
    }
};
