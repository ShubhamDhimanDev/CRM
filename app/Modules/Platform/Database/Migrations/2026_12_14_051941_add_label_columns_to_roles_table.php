<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Display and protection columns on spatie's `roles` table (DES-0003 "Database
 * schema"). The package migration before this one stays unchanged; `name` is
 * used as the stable role key. `label` has a default because SQLite cannot add
 * a NOT NULL column without one.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->string('label', 100)->default('');
            $table->string('description', 255)->nullable();
            $table->boolean('is_system')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn(['label', 'description', 'is_system']);
        });
    }
};
