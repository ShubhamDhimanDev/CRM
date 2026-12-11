<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Primary team and deactivation on the shared-kernel `users` table (DES-0003 A5, A6).
 * Both columns are nullable, so this is a metadata-only change on a populated table.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('primary_team_id')->nullable()->index()->constrained('teams')->restrictOnDelete();
            $table->timestamp('deactivated_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['primary_team_id']);
            $table->dropIndex(['primary_team_id']);
            $table->dropColumn(['primary_team_id', 'deactivated_at']);
        });
    }
};
