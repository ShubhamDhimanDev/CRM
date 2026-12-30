<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Conversations of a messaging app, such as WhatsApp, and their messages
 * (DES-0036). A customer is known by the id the app gives them, by their phone
 * number, or by both: an app may leave out the number. Ids of the provider are
 * compared exactly (`utf8mb4_bin` on MySQL).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $exact = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true) ? 'utf8mb4_bin' : null;

        Schema::create('chats', function (Blueprint $table) use ($exact) {
            $table->id();
            $table->string('channel', 50);
            $table->string('account_id', 64);
            $customerId = $table->string('customer_id', 191)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('profile_name', 255)->nullable();
            $table->foreignId('contact_id')->constrained('contacts')->restrictOnDelete();
            $table->string('context_type', 100)->nullable();
            $table->unsignedBigInteger('context_id')->nullable();
            $table->unsignedInteger('unread_count')->default(0);
            $table->dateTime('last_message_at');
            $table->dateTime('last_inbound_at')->nullable();
            $table->dateTime('done_at')->nullable();
            $table->dateTime('lead_captured_at')->nullable();
            $table->timestamps();

            $table->unique(['channel', 'account_id', 'customer_id']);
            $table->unique(['channel', 'account_id', 'phone']);
            $table->index(['contact_id', 'last_message_at']);
            $table->index(['context_type', 'context_id', 'last_message_at']);
            $table->index(['done_at', 'last_message_at']);

            if ($exact !== null) {
                $customerId->collation($exact);
            }
        });

        Schema::create('chat_messages', function (Blueprint $table) use ($exact) {
            $table->id();
            $table->foreignId('chat_id')->constrained('chats')->restrictOnDelete();
            $table->string('direction', 10);
            $table->string('kind', 20);
            $providerId = $table->string('provider_message_id', 255)->nullable()->unique();
            $table->mediumText('text')->nullable();
            $table->text('file')->nullable();
            $table->text('ad')->nullable();
            $table->text('template')->nullable();
            $table->string('status', 12)->nullable();
            $table->string('error', 1000)->nullable();
            $idempotencyKey = $table->string('idempotency_key', 64)->nullable()->unique();
            $table->foreignId('sent_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->dateTime('attempted_at')->nullable();
            $table->dateTime('occurred_at');
            $table->timestamps();

            $table->index(['chat_id', 'occurred_at', 'id']);

            if ($exact !== null) {
                $providerId->collation($exact);
                $idempotencyKey->collation($exact);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chats');
    }
};
