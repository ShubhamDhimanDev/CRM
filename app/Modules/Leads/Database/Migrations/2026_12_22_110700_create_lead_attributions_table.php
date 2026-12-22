<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How a deal first arrived (DES-0007 "Leads", #5, #6, #9): one row per deal.
 * Filterable values are indexed with `deal_id` last; URLs are text and not
 * filtered. `escalated_at` is checked per candidate and not indexed.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('lead_attributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->unique()->constrained('deals')->restrictOnDelete();
            $table->foreignId('source_id')->constrained('lead_sources')->restrictOnDelete();
            $table->string('channel', 50);
            $table->string('utm_source', 255)->nullable();
            $table->string('utm_medium', 255)->nullable();
            $table->string('utm_campaign', 255)->nullable();
            $table->string('utm_term', 255)->nullable();
            $table->string('utm_content', 255)->nullable();
            $table->text('referrer')->nullable();
            $table->text('landing_page')->nullable();
            $table->json('click_ids')->nullable();
            $table->string('campaign_id', 100)->nullable();
            $table->string('adset_id', 100)->nullable();
            $table->string('ad_id', 100)->nullable();
            $table->string('form_external_id', 100)->nullable();
            $table->string('campaign_name', 255)->nullable();
            $table->string('adset_name', 255)->nullable();
            $table->string('ad_name', 255)->nullable();
            $table->string('form_name', 255)->nullable();
            $table->string('postcode', 20)->nullable();
            $table->string('locality', 100)->nullable();
            $table->foreignId('service_area_id')->nullable()->index()->constrained('service_areas')->restrictOnDelete();
            $table->boolean('out_of_area')->default(false);
            $table->dateTime('escalated_at')->nullable();
            $table->dateTime('captured_at');

            $table->index(['source_id', 'deal_id']);
            $table->index(['channel', 'deal_id']);
            $table->index(['utm_campaign', 'deal_id']);
            $table->index(['campaign_name', 'deal_id']);
            $table->index(['out_of_area', 'deal_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lead_attributions');
    }
};
