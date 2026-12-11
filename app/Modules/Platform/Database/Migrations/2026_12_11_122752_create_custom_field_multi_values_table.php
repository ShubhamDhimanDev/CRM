<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-select values, one row per selected option (DES-0005 C1).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('custom_field_multi_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('field_id')->constrained('custom_fields')->restrictOnDelete();
            $table->unsignedBigInteger('entity_id');
            $table->string('value', 64);

            $table->unique(['field_id', 'entity_id', 'value']);
            $table->index(['field_id', 'value', 'entity_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('custom_field_multi_values');
    }
};
