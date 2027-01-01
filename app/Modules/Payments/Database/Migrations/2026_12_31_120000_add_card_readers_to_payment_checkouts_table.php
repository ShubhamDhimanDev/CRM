<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payments on a card reader (DES-0040) next to visits to a payment page: the
 * reader, who started it and why it failed.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('payment_checkouts', function (Blueprint $table) {
            $table->string('reader_id', 100)->nullable()->after('external_id');
            $table->string('reader_name', 60)->nullable()->after('reader_id');
            $table->string('failure_reason', 255)->nullable()->after('status');
            $table->foreignId('started_by')->nullable()->after('expires_at')->index()->constrained('users')->restrictOnDelete();

            $table->index(['reader_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payment_checkouts', function (Blueprint $table) {
            $table->dropIndex(['reader_id', 'status']);
            $table->dropConstrainedForeignId('started_by');
            $table->dropColumn(['reader_id', 'reader_name', 'failure_reason']);
        });
    }
};
