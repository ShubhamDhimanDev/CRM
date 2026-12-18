<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The append-only run log (DES-0008): one row per attempt to run a step.
 * It keeps its own copy of the step, action and subject, so it stays
 * readable after the scheduled row is pruned (the one `nullOnDelete` FK).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('automation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rule_id')->constrained('automation_rules')->restrictOnDelete();
            $table->foreignId('scheduled_action_id')->nullable()->index()->constrained('scheduled_actions')->nullOnDelete();
            $table->string('step', 64);
            $table->string('action', 100);
            $table->string('subject_type', 100)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('outcome', 30);
            $table->string('message', 1000)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->dateTime('ran_at', precision: 3);

            $table->index(['rule_id', 'id']);
            $table->index(['subject_type', 'subject_id', 'id']);
            $table->index(['outcome', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('automation_runs');
    }
};
