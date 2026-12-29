<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which assets of a company, such as vehicles, a deal is about (DES-0026).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('deal_assets', function (Blueprint $table) {
            $table->foreignId('deal_id')->constrained('deals')->cascadeOnDelete();
            $table->foreignId('company_asset_id')->index()->constrained('company_assets')->restrictOnDelete();

            $table->primary(['deal_id', 'company_asset_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('deal_assets');
    }
};
