<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Invitation-only onboarding (DES-0003 A7). Only the SHA-256 hash of the token is stored.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->string('email', 255)->index();
            $table->string('name', 255)->nullable();
            $table->json('role_names');
            $table->json('team_ids');
            $table->foreignId('primary_team_id')->nullable()->index()->constrained('teams')->restrictOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->foreignId('invited_by')->index()->constrained('users')->restrictOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('accepted_user_id')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invitations');
    }
};
