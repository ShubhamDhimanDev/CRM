<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What an ad platform was told about a deal that came from one of its ads
 * (DES-0036, #10). Each event goes out once per deal. It keeps no personal
 * data: what is sent is read from the deal at that moment.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('ad_conversions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained('deals')->cascadeOnDelete();
            $table->string('platform', 50);
            $table->string('event', 20);
            $table->string('status', 12);
            $table->string('error', 500)->nullable();
            $table->dateTime('occurred_at');
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['deal_id', 'platform', 'event']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ad_conversions');
    }
};
