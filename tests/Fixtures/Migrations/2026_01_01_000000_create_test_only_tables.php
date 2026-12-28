<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tables of the models that exist only in the tests. `TestCase` adds this
 * folder to the migrator, so they are made with the other tables, before the
 * transaction of the first test: MySQL and MariaDB commit the open transaction
 * when a table is created, dropped or gets a trigger, so a test must not do so.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (['testing_service_jobs' => true, 'testing_sites' => false] as $name => $softDeletes) {
            Schema::create($name, function (Blueprint $table) use ($softDeletes): void {
                $table->id();
                $table->string('name');
                $table->timestamps();

                if ($softDeletes) {
                    $table->foreignId('owner_id')->nullable();
                    $table->foreignId('team_id')->nullable();
                    $table->softDeletes();
                }
            });
        }

        Schema::create('visible_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_id')->nullable();
            $table->foreignId('assigned_to_id')->nullable();
            $table->foreignId('team_id')->nullable();
            $table->timestamps();
        });

        Schema::create('audited_service_jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('status');
            $table->integer('amount')->nullable();
            $table->string('access_code')->nullable();
            $table->text('bank_reference')->nullable();
            $table->string('webhook_token')->nullable();
            $table->string('internal_ref')->nullable();
            $table->text('settings')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('audited_private_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->text('title');
            $table->string('email');
            $table->string('number');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['audited_private_notes', 'audited_service_jobs', 'visible_records', 'testing_sites', 'testing_service_jobs'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
