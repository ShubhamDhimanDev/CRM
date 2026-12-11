<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only audit log (DES-0003 A8). No created_at/updated_at: `occurred_at` is the
 * creation time with millisecond precision. Composite indexes end with `id` for the
 * viewer's newest-first cursor pagination.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->dateTime('occurred_at', precision: 3)->index();
            $table->string('event', 100);
            $table->string('actor_type', 20);
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('actor_label', 255)->nullable();
            $table->string('subject_type', 100)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_label', 255)->nullable();
            $table->json('diff')->nullable();
            $table->json('context')->nullable();
            $table->string('source', 20);
            $table->char('request_id', 36)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();

            $table->index(['event', 'id']);
            $table->index(['actor_id', 'id']);
            $table->index(['subject_type', 'id']);
            $table->index(['subject_type', 'subject_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
