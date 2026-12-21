<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per verified inbound webhook (DES-0004 I4, "Database schema").
 * The unique `(provider, event_id)` is the idempotency key. `payload` holds
 * the raw body, encrypted; rows are pruned after 30 or 90 days.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('webhook_calls', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 50);
            $table->string('event_id', 191);
            $table->string('event_type', 100)->nullable();
            $table->foreignId('connection_id')->nullable()->constrained('integration_connections')->nullOnDelete();
            $table->longText('payload');
            $table->json('headers')->nullable();
            $table->string('status', 20);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->dateTime('received_at', precision: 3);
            $table->dateTime('processed_at', precision: 3)->nullable();
            $table->string('last_error', 1000)->nullable();

            $table->unique(['provider', 'event_id']);
            $table->index(['status', 'received_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('webhook_calls');
    }
};
