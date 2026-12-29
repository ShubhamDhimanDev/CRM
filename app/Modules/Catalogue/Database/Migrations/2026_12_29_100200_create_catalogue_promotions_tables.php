<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Promotions and the items they are limited to (DES-0027). The first and last
 * day are `Y-m-d` days of the business; no last day means until it is
 * switched off. Never deleted, because quotes refer to them.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('catalogue_promotions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('kind', 20);
            $table->unsignedSmallInteger('buy_quantity')->nullable();
            $table->unsignedSmallInteger('pay_quantity')->nullable();
            $table->decimal('amount_off', 19, 4)->nullable();
            $table->decimal('percent', 7, 4)->nullable();
            $table->string('scope', 10);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'starts_on']);
        });

        Schema::create('catalogue_promotion_items', function (Blueprint $table) {
            $table->foreignId('promotion_id')->constrained('catalogue_promotions')->cascadeOnDelete();
            $table->foreignId('catalogue_item_id')->index()->constrained('catalogue_items')->cascadeOnDelete();

            $table->primary(['promotion_id', 'catalogue_item_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('catalogue_promotion_items');
        Schema::dropIfExists('catalogue_promotions');
    }
};
