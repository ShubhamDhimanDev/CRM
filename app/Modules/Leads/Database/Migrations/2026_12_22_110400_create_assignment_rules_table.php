<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ordered auto-assignment rules (DES-0007 "Leads", #17); the first active match
 * wins. `last_assigned_user_id` is the round-robin pointer, moved under a lock
 * on the rule row. Archived, never deleted.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('assignment_rules', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('name', 100);
            $table->unsignedInteger('position')->default(0);
            $table->json('conditions');
            $table->string('strategy', 20);
            $table->foreignId('team_id')->nullable()->index()->constrained('teams')->restrictOnDelete();
            $table->foreignId('last_assigned_user_id')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('assignment_rules');
    }
};
