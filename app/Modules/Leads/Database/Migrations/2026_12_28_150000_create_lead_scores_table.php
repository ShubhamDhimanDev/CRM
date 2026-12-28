<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How promising a deal is (DES-0021 "Scoring", #18): one row per deal, worked
 * out again when its answers or the scoring settings change. Both filterable
 * values are indexed with `deal_id` last. `alerted_at` keeps the managers'
 * alert (#25) to once per deal.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('lead_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->unique()->constrained('deals')->cascadeOnDelete();
            $table->unsignedTinyInteger('score');
            $table->string('band', 50);
            $table->json('reasons');
            $table->dateTime('alerted_at')->nullable();
            $table->dateTime('scored_at');

            $table->index(['score', 'deal_id']);
            $table->index(['band', 'deal_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lead_scores');
    }
};
