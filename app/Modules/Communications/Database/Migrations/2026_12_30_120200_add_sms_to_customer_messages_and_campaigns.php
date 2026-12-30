<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SMS campaigns, the consent they need and the provider's word on whether a
 * message arrived (DES-0034). A consent is for an email address or for a phone
 * number.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('customer_messages', function (Blueprint $table) {
            $table->dateTime('delivered_at')->nullable()->after('sent_at');
        });

        Schema::table('email_campaigns', function (Blueprint $table) {
            $table->string('channel', 10)->default('email')->after('name');
        });

        Schema::table('marketing_consents', function (Blueprint $table) {
            $table->string('email', 255)->nullable()->change();
            $table->string('phone', 16)->nullable()->after('email')->index();
        });
    }

    /**
     * Reverse the migrations. A consent to SMS cannot be kept without its
     * phone number.
     */
    public function down(): void
    {
        DB::table('marketing_consents')->whereNull('email')->delete();

        Schema::table('marketing_consents', function (Blueprint $table) {
            $table->dropIndex(['phone']);
            $table->dropColumn('phone');
            $table->string('email', 255)->nullable(false)->change();
        });

        Schema::table('email_campaigns', function (Blueprint $table) {
            $table->dropColumn('channel');
        });

        Schema::table('customer_messages', function (Blueprint $table) {
            $table->dropColumn('delivered_at');
        });
    }
};
