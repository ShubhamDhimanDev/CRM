<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Personal and shared list views (DES-0005 C8, C9). `key` is set only for
 * pack-seeded shared views; several NULL keys are allowed by the unique index.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('saved_views', function (Blueprint $table) {
            $table->id();
            $table->string('list_key', 100);
            $table->string('key', 64)->nullable();
            $table->string('name', 100);
            $table->string('visibility', 20);
            $table->foreignId('owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->json('filters');
            $table->json('columns');
            $table->json('sort')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['list_key', 'visibility', 'position']);
            $table->unique(['list_key', 'key']);
            $table->index(['owner_id', 'list_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('saved_views');
    }
};
