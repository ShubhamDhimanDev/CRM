<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bulk price changes (DES-0009 "Catalogue", #38), like `import_runs`:
 * items are changed in `id` order, and `processed_until_id` is where a
 * retried run goes on.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('catalogue_price_changes', function (Blueprint $table) {
            $table->id();
            $table->json('filters');
            $table->string('target', 10);
            $table->string('operation', 10);
            $table->decimal('value', 19, 4);
            $table->string('status', 12);
            $table->unsignedBigInteger('processed_until_id')->default(0);
            $table->unsignedInteger('item_count')->default(0);
            $table->foreignId('started_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();

            $table->index(['started_by', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('catalogue_price_changes');
    }
};
