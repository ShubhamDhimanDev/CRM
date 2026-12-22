<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stages of a pipeline (DES-0007 "Pipelines", #22, K13). Type and purpose
 * rules (one won, one lost, at least one open; a purpose once per pipeline)
 * are kept by the Actions. Archived, never deleted.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('pipeline_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pipeline_id')->constrained('pipelines')->restrictOnDelete();
            $table->string('key', 64);
            $table->string('name', 100);
            $table->string('type', 10);
            $table->string('purpose', 50)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->json('required_fields')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['pipeline_id', 'key']);
            $table->index(['pipeline_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pipeline_stages');
    }
};
