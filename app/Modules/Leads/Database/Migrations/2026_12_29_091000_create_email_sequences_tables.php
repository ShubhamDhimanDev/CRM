<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email sequences (DES-0025, #54): the emails a customer gets one after the
 * other while their deal stays in a stage. A removed sequence is archived,
 * because the automation log and sent emails still name it.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('email_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->foreignId('stage_id')->constrained('pipeline_stages')->restrictOnDelete();
            $table->boolean('stops_on_reply')->default(true);
            $table->boolean('is_active')->default(false);
            $table->dateTime('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('email_sequence_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_sequence_id')->constrained('email_sequences')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->unsignedSmallInteger('wait_value');
            $table->string('wait_unit', 10);
            $table->char('send_at', 5)->nullable();
            $table->string('subject', 255);
            $table->text('body');
            $table->timestamps();

            $table->index(['email_sequence_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('email_sequence_emails');
        Schema::dropIfExists('email_sequences');
    }
};
