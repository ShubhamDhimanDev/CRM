<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CSV export runs (DES-0007 "Import and export runs", A1): a snapshot of the
 * list state that was exported. Files live on the private disk and are
 * deleted after 7 days.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('export_runs', function (Blueprint $table) {
            $table->id();
            $table->string('exporter', 100);
            $table->string('status', 20);
            $table->json('filters');
            $table->json('columns');
            $table->unsignedInteger('row_count')->default(0);
            $table->string('file_path', 255)->nullable();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();

            $table->index(['requested_by', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('export_runs');
    }
};
