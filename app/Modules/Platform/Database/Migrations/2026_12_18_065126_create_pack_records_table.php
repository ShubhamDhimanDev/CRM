<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a pack seeded (DES-0006 P5): an item is created only if it was never
 * seeded before, so admin edits and deletions survive every upgrade. The
 * record is a morph reference to any module's record; settings and module
 * switches have no record id.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('pack_records', function (Blueprint $table) {
            $table->id();
            $table->string('pack_key', 64);
            $table->string('section', 64);
            $table->string('record_key', 191);
            $table->string('record_type', 100)->nullable();
            $table->unsignedBigInteger('record_id')->nullable();
            $table->string('outcome', 20);
            $table->string('pack_version', 20);
            $table->dateTime('seeded_at');

            $table->unique(['pack_key', 'section', 'record_key']);
            $table->index(['record_type', 'record_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pack_records');
    }
};
