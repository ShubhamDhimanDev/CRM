<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every change of the quantity on hand (DES-0027), never changed afterwards.
 * `source_type` and `source_id` name the document that moved the stock, such
 * as an invoice; it moves an item at most once in each direction.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('catalogue_stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('catalogue_item_id')->constrained('catalogue_items')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->decimal('quantity', 15, 4);
            $table->decimal('balance', 15, 4);
            $table->string('note', 255)->nullable();
            $table->string('source_type', 100)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['catalogue_item_id', 'id']);
            $table->unique(['source_type', 'source_id', 'catalogue_item_id', 'kind'], 'catalogue_stock_movements_source_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('catalogue_stock_movements');
    }
};
