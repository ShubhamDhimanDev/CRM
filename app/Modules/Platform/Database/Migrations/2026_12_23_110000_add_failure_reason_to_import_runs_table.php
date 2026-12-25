<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Why an import stopped, for the person who started it, and an uploaded file
 * that is deleted while its run stays as a record (TASK-0065).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('import_runs', function (Blueprint $table) {
            $table->string('file_path')->nullable()->change();
            $table->string('failure_reason')->nullable()->after('report_path');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('import_runs')->whereNull('file_path')->update(['file_path' => '']);

        Schema::table('import_runs', function (Blueprint $table) {
            $table->string('file_path')->nullable(false)->change();
            $table->dropColumn('failure_reason');
        });
    }
};
