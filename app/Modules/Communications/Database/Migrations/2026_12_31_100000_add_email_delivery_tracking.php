<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What an email service reports about an email (DES-0039), and the addresses
 * that take no email.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('customer_messages', function (Blueprint $table) {
            $table->dateTime('bounced_at')->nullable()->after('delivered_at');
            $table->dateTime('complained_at')->nullable()->after('bounced_at');
        });

        Schema::create('bounced_addresses', function (Blueprint $table) {
            $table->id();
            $table->string('email', 255)->unique();
            $table->string('reason', 255);
            $table->foreignId('customer_message_id')->nullable()->constrained('customer_messages')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bounced_addresses');

        Schema::table('customer_messages', function (Blueprint $table) {
            $table->dropColumn(['bounced_at', 'complained_at']);
        });
    }
};
