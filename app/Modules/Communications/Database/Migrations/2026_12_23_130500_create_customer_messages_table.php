<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Messages sent to customers (DES-0008 "Communications templates and
 * outbound log"). `idempotency_key` stops a second sending and is compared
 * exactly (`utf8mb4_bin` on MySQL). `to_address` is null for a message that
 * was skipped because the contact could not be reached.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $isMysql = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);

        Schema::create('customer_messages', function (Blueprint $table) use ($isMysql) {
            $table->id();
            $idempotencyKey = $table->string('idempotency_key', 191)->nullable()->unique();
            $table->string('template_key', 64)->nullable();
            $table->string('channel', 10);
            $table->foreignId('contact_id')->constrained('contacts')->restrictOnDelete();
            $table->string('context_type', 100)->nullable();
            $table->unsignedBigInteger('context_id')->nullable();
            $table->string('to_address', 255)->nullable();
            $table->string('subject', 255)->nullable();
            $table->mediumText('body');
            $table->string('status', 12);
            $table->string('provider_message_id', 191)->nullable();
            $table->string('error', 1000)->nullable();
            $table->foreignId('sent_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();

            $table->index(['contact_id', 'id']);
            $table->index(['context_type', 'context_id', 'id']);
            $table->index(['status', 'id']);

            if ($isMysql) {
                $idempotencyKey->collation('utf8mb4_bin');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_messages');
    }
};
