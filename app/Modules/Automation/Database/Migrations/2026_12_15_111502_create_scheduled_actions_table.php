<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per rule step planned for a subject (DES-0008 N1, N4). The unique
 * idempotency key makes a re-delivered trigger plan nothing new.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('scheduled_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rule_id')->constrained('automation_rules')->restrictOnDelete();
            $table->string('step', 64);
            $table->string('action', 100);
            $table->string('subject_type', 100);
            $table->unsignedBigInteger('subject_id');
            $table->dateTime('due_at');
            $table->string('status', 12);
            $table->string('idempotency_key', 191)->unique();
            $table->json('context')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('claimed_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();

            $table->index(['rule_id', 'status']);
            $table->index(['subject_type', 'subject_id', 'status']);
            $table->index(['status', 'due_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scheduled_actions');
    }
};
