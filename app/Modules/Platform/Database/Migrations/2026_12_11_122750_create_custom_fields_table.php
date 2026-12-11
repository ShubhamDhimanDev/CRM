<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Custom field definitions (DES-0005 C1, C4). `key` and `type` are immutable;
 * fields are archived, never deleted.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('custom_fields', function (Blueprint $table) {
            $table->id();
            $table->string('entity', 100);
            $table->string('key', 64);
            $table->string('label', 100);
            $table->string('type', 30);
            $table->json('config')->nullable();
            $table->json('options')->nullable();
            $table->boolean('is_required')->default(false);
            $table->string('help_text', 255)->nullable();
            $table->string('group', 100)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->boolean('show_on_documents')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['entity', 'key']);
            $table->index(['entity', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('custom_fields');
    }
};
