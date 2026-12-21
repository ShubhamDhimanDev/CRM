<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per authorised provider account, install-wide or per user
 * (DES-0004 I2, "Database schema"). `credentials` holds the encrypted
 * secrets (cast `encrypted:array`), null after a disconnect. "One open
 * install-wide connection per provider" is enforced in `ConnectProvider`:
 * partial unique indexes are not portable (ADR-0007).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('integration_connections', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 50);
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('label', 100);
            $table->string('status', 20);
            $table->text('credentials')->nullable();
            $table->json('settings')->nullable();
            $table->string('external_account_id', 191)->nullable()->index();
            $table->timestamp('token_expires_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_error_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['provider', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('integration_connections');
    }
};
