<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deals, which are also captured leads (DES-0007 "Pipelines", K1, K4).
 *
 * `value` follows the install-wide money rule (DES-0009 M10): `decimal(19, 4)`,
 * rounded to the currency's minor units by the `AsMoney` cast. Scope and
 * status indexes end with the list sort (`created_at`, `id`); the board reads
 * (`stage_id`, `stage_entered_at`, `id`) (K20). The FULLTEXT index on `title`
 * exists only on MySQL.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('deals', function (Blueprint $table) {
            $table->id();
            $table->string('title', 255);
            $table->foreignId('contact_id')->constrained('contacts')->restrictOnDelete();
            $table->foreignId('pipeline_id')->constrained('pipelines')->restrictOnDelete();
            $table->foreignId('stage_id')->constrained('pipeline_stages')->restrictOnDelete();
            $table->string('status', 10);
            $table->decimal('value', 19, 4)->nullable();
            $table->string('priority', 10)->default('normal');
            $table->foreignId('owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->restrictOnDelete();
            $table->dateTime('stage_entered_at');
            $table->dateTime('first_contacted_at')->nullable();
            $table->dateTime('last_activity_at')->nullable();
            $table->dateTime('won_at')->nullable();
            $table->dateTime('lost_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('lost_reason_id')->nullable()->index()->constrained('lost_reasons')->restrictOnDelete();
            $table->string('lost_note', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['contact_id', 'status']);
            $table->index(['pipeline_id', 'status', 'created_at', 'id']);
            $table->index(['stage_id', 'stage_entered_at', 'id']);
            $table->index(['status', 'created_at', 'id']);
            $table->index(['status', 'closed_at']);
            $table->index(['owner_id', 'status', 'created_at', 'id']);
            $table->index(['team_id', 'status', 'created_at', 'id']);

            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $table->fullText('title');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('deals');
    }
};
