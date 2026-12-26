<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whether the users of a role must sign in with a second factor (DES-0003
 * "2FA per role", TASK-0141). On for the Owner and Admin roles that already
 * exist; new installs get it from `DefaultRole`.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->boolean('requires_two_factor')->default(false);
        });

        DB::table('roles')->whereIn('name', ['owner', 'admin'])->update(['requires_two_factor' => true]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn('requires_two_factor');
        });
    }
};
