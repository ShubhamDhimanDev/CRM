<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lets a step know which job may run it (`claim_token`), that it was
 * cancelled while running (`cancel_requested_at`), and whether its failure
 * was announced (`failure_announced_at`).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('scheduled_actions', function (Blueprint $table) {
            $table->string('claim_token', 32)->nullable()->after('claimed_at');
            $table->dateTime('cancel_requested_at')->nullable()->after('claim_token');
            $table->dateTime('failure_announced_at')->nullable()->after('finished_at');
        });

        DB::table('scheduled_actions')->where('status', 'failed')->update(['failure_announced_at' => DB::raw('finished_at')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('scheduled_actions', function (Blueprint $table) {
            $table->dropColumn(['claim_token', 'cancel_requested_at', 'failure_announced_at']);
        });
    }
};
