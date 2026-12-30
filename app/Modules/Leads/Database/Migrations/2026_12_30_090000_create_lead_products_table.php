<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The products a customer asked about (DES-0032, #3). `name` is a copy, and
 * all there is for a product that is not in the catalogue. An item is on a
 * deal once; `RecordLeadProducts` sees to that, one capture at a time.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('lead_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained('deals')->cascadeOnDelete();
            $table->foreignId('catalogue_item_id')->nullable()->index()->constrained('catalogue_items')->nullOnDelete();
            $table->string('name', 255);
            $table->dateTime('created_at');

            $table->unique(['deal_id', 'catalogue_item_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lead_products');
    }
};
