<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The lines of an invoice (DES-0009 "Quotes", DES-0011). Item, price and tax rate are
 * copied, so later changes in the catalogue or the settings change nothing.
 * `tax_rate_key` names a rate of `platform.tax` and has no foreign key. The
 * amounts are the calculator's, rounded.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->foreignId('catalogue_item_id')->nullable()->index()->constrained('catalogue_items')->restrictOnDelete();
            $table->string('sku', 64)->nullable();
            $table->text('description');
            $table->decimal('quantity', 15, 4);
            $table->string('unit', 20)->nullable();
            $table->decimal('unit_price', 19, 4);
            $table->decimal('cost_price', 19, 4)->nullable();
            $table->string('discount_type', 10)->nullable();
            $table->decimal('discount_value', 19, 4)->nullable();
            $table->string('tax_rate_key', 64);
            $table->string('tax_name', 100);
            $table->decimal('tax_percent', 7, 4);
            $table->decimal('subtotal', 19, 4);
            $table->decimal('discount', 19, 4);
            $table->decimal('document_discount_share', 19, 4);
            $table->decimal('net', 19, 4);
            $table->decimal('tax', 19, 4);
            $table->decimal('total', 19, 4);
            $table->timestamps();

            $table->index(['invoice_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoice_lines');
    }
};
