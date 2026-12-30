<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Calls that run through the connected phone provider (DES-0034, #12, #13).
 * What came of a call is on the timeline; these rows only follow it.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('phone_calls', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 50);
            $table->string('external_id', 100)->nullable();
            $table->string('direction', 10);
            $table->string('phone', 16);
            $table->foreignId('contact_id')->nullable()->constrained('contacts')->restrictOnDelete();
            $table->nullableMorphs('context');
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('outcome', 20)->nullable();
            $table->unsignedInteger('seconds')->nullable();
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'external_id']);
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('phone_calls');
    }
};
