<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What an email needs besides its plain text (`body`) to be sent, and to be
 * tried again: the finished HTML and its attachments, a JSON list of
 * `{path, name}` on the private disk.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('customer_messages', function (Blueprint $table) {
            $table->mediumText('html')->nullable()->after('body');
            $table->json('attachments')->nullable()->after('html');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customer_messages', function (Blueprint $table) {
            $table->dropColumn(['html', 'attachments']);
        });
    }
};
