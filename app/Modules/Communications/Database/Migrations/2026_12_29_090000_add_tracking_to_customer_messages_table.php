<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Opens and unsubscribing (DES-0025): `link_token` is in the addresses of an
 * email that the customer's mail program or the customer opens, `is_marketing`
 * marks a message a customer can unsubscribe from.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $isMysql = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);

        Schema::table('customer_messages', function (Blueprint $table) use ($isMysql) {
            $linkToken = $table->string('link_token', 40)->nullable()->unique();
            $table->boolean('is_marketing')->default(false);
            $table->dateTime('opened_at')->nullable();
            $table->unsignedInteger('open_count')->default(0);

            if ($isMysql) {
                $linkToken->collation('utf8mb4_bin');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customer_messages', function (Blueprint $table) {
            $table->dropUnique(['link_token']);
        });

        Schema::table('customer_messages', function (Blueprint $table) {
            $table->dropColumn(['link_token', 'is_marketing', 'opened_at', 'open_count']);
        });
    }
};
