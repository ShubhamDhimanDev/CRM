<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The last summary of a deal (DES-0045): one for people who may read chats,
 * and one without chats for the others.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('deal_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained('deals')->cascadeOnDelete();
            $table->boolean('includes_chats');
            $table->text('text');
            $table->json('email_thread_ids');
            $table->foreignId('written_for')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('written_at');
            $table->timestamps();

            $table->unique(['deal_id', 'includes_chats']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('deal_summaries');
    }
};
