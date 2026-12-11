<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Typed EAV values, one row per (field, record) (DES-0005 C1, C3). Exactly one
 * `value_*` column is filled per row; an empty value deletes the row.
 * `entity_id` has no FK: the field decides the record table.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('custom_field_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('field_id')->constrained('custom_fields')->restrictOnDelete();
            $table->unsignedBigInteger('entity_id');
            $table->string('value_string', 255)->nullable();
            $table->decimal('value_number', 20, 6)->nullable();
            $table->date('value_date')->nullable();
            $table->boolean('value_bool')->nullable();
            $table->timestamps();

            $table->unique(['field_id', 'entity_id']);
            $table->index(['field_id', 'value_string', 'entity_id']);
            $table->index(['field_id', 'value_number', 'entity_id']);
            $table->index(['field_id', 'value_date', 'entity_id']);
            $table->index(['field_id', 'value_bool', 'entity_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('custom_field_values');
    }
};
