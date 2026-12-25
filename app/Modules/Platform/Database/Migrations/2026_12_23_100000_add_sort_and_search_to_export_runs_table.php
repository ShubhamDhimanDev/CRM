<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The rest of the exported list's state (TASK-0066): a queued export has the
 * order and the search term the user saw.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('export_runs', function (Blueprint $table) {
            $table->json('sort')->nullable()->after('columns');
            $table->string('search', 100)->default('')->after('sort');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('export_runs', function (Blueprint $table) {
            $table->dropColumn(['sort', 'search']);
        });
    }
};
