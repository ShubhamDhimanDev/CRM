<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The counters of document numbers (DES-0009 "Numbering", DES-0002 P6): one
 * row per registered sequence such as `quotes.quote`. The row is locked
 * while a document takes its number, so numbers have no gaps.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('number_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('pattern', 100);
            $table->unsignedBigInteger('next_number')->default(1);
            $table->string('reset_period', 10)->default('never');
            $table->string('current_period', 7)->nullable();
            $table->foreignId('updated_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('number_sequences');
    }
};
