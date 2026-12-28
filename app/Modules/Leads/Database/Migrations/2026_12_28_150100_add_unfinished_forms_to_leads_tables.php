<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Forms a visitor did not finish (DES-0021 "Unfinished forms", #4).
 * `consent_text` is what the visitor agreed to before anything was sent. On
 * the attribution the flag marks the deal until the customer sends the form.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('lead_submissions', function (Blueprint $table) {
            $table->boolean('is_incomplete')->default(false)->after('status');
            $table->string('consent_text', 500)->nullable()->after('payload');
        });

        Schema::table('lead_attributions', function (Blueprint $table) {
            $table->boolean('is_incomplete')->default(false)->after('out_of_area');

            $table->index(['is_incomplete', 'deal_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('lead_attributions', function (Blueprint $table) {
            $table->dropIndex(['is_incomplete', 'deal_id']);
        });

        Schema::table('lead_attributions', function (Blueprint $table) {
            $table->dropColumn('is_incomplete');
        });

        Schema::table('lead_submissions', function (Blueprint $table) {
            $table->dropColumn(['is_incomplete', 'consent_text']);
        });
    }
};
