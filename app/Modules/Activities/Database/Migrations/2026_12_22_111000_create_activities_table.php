<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Timeline entries (DES-0007 "Activities", K7, K17): where it happened
 * (`subject`), the worked record whose timeline shows it (`context`, usually a
 * deal) and the contact. `occurred_at` keeps milliseconds so entries of one
 * request sort in order. Only manual entries are soft-deleted; `deleted_at`
 * stays out of the indexes.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->string('type', 64);
            $table->string('subject_type', 100);
            $table->unsignedBigInteger('subject_id');
            $table->string('context_type', 100)->nullable();
            $table->unsignedBigInteger('context_id')->nullable();
            $table->foreignId('contact_id')->nullable()->constrained('contacts')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->dateTime('occurred_at', precision: 3);
            $table->string('summary', 255);
            $table->text('body')->nullable();
            $table->json('properties')->nullable();
            $table->boolean('counts_as_contact')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['subject_type', 'subject_id', 'id']);
            $table->index(['context_type', 'context_id', 'occurred_at', 'id']);
            $table->index(['contact_id', 'occurred_at', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('activities');
    }
};
