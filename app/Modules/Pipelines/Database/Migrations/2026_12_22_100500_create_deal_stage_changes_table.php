<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every stage a deal entered (DES-0007 K14), for later funnel and
 * time-in-stage reports. `from_stage_id` is null for the creation row;
 * `changed_by` is null for the system.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('deal_stage_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained('deals')->restrictOnDelete();
            $table->foreignId('from_stage_id')->nullable()->index()->constrained('pipeline_stages')->restrictOnDelete();
            $table->foreignId('to_stage_id')->constrained('pipeline_stages')->restrictOnDelete();
            $table->foreignId('changed_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->dateTime('changed_at');

            $table->index(['deal_id', 'id']);
            $table->index(['to_stage_id', 'changed_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('deal_stage_changes');
    }
};
