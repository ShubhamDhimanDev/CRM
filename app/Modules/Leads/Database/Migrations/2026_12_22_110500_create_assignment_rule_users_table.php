<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The users an assignment rule hands leads to, in rotation order (DES-0007
 * "Leads"). Rows go with their rule; a user with rows cannot be deleted.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('assignment_rule_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_rule_id')->constrained('assignment_rules')->cascadeOnDelete();
            $table->foreignId('user_id')->index()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('position')->default(0);

            $table->unique(['assignment_rule_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('assignment_rule_users');
    }
};
