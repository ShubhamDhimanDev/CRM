<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Connected mailboxes and the emails logged from them (DES-0012 "Database
 * schema"). Texts, participants and headers are encrypted. The ids of the
 * provider are compared exactly (`utf8mb4_bin` on MySQL).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $exact = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true) ? 'utf8mb4_bin' : null;

        Schema::create('mailboxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('provider', 50);
            $table->string('address', 255)->index();
            $table->string('status', 20);
            $table->string('sync_cursor', 191)->nullable();
            $table->dateTime('catch_up_from')->nullable();
            $table->string('catch_up_page', 1000)->nullable();
            $table->dateTime('connected_at');
            $table->dateTime('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'address']);
            $table->index(['status', 'synced_at']);
        });

        Schema::create('email_threads', function (Blueprint $table) use ($exact) {
            $table->id();
            $table->foreignId('mailbox_id')->constrained('mailboxes')->restrictOnDelete();
            $providerId = $table->string('provider_thread_id', 191)->nullable();
            $table->string('context_type', 100)->nullable();
            $table->unsignedBigInteger('context_id')->nullable();
            $table->string('subject', 255)->nullable();
            $table->boolean('is_private')->default(false);
            $table->dateTime('last_email_at');
            $table->timestamps();

            $table->unique(['mailbox_id', 'provider_thread_id']);
            $table->index(['context_type', 'context_id', 'last_email_at']);

            if ($exact !== null) {
                $providerId->collation($exact);
            }
        });

        Schema::create('email_thread_contact', function (Blueprint $table) {
            $table->foreignId('email_thread_id')->constrained('email_threads')->restrictOnDelete();
            $table->foreignId('contact_id')->constrained('contacts')->restrictOnDelete();

            $table->primary(['email_thread_id', 'contact_id']);
            $table->index(['contact_id', 'email_thread_id']);
        });

        Schema::create('emails', function (Blueprint $table) use ($exact) {
            $table->id();
            $table->foreignId('email_thread_id')->constrained('email_threads')->restrictOnDelete();
            $table->foreignId('mailbox_id')->constrained('mailboxes')->restrictOnDelete();
            $providerId = $table->string('provider_message_id', 191)->nullable();
            $table->string('message_id_hash', 64)->nullable()->index();
            $table->string('direction', 10);
            $table->mediumText('from')->nullable();
            $table->mediumText('to')->nullable();
            $table->mediumText('cc')->nullable();
            $table->mediumText('bcc')->nullable();
            $table->mediumText('reply_headers')->nullable();
            $table->mediumText('text')->nullable();
            $table->mediumText('html')->nullable();
            $table->boolean('is_cut')->default(false);
            $table->json('attachments')->nullable();
            $table->boolean('is_automatic')->default(false);
            $table->string('status', 12)->nullable();
            $table->string('error', 1000)->nullable();
            $idempotencyKey = $table->string('idempotency_key', 64)->nullable()->unique();
            $table->foreignId('sent_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->dateTime('attempted_at')->nullable();
            $table->dateTime('occurred_at');
            $table->timestamps();

            $table->unique(['mailbox_id', 'provider_message_id']);
            $table->index(['email_thread_id', 'occurred_at']);
            $table->index(['status', 'id']);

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
        Schema::dropIfExists('emails');
        Schema::dropIfExists('email_thread_contact');
        Schema::dropIfExists('email_threads');
        Schema::dropIfExists('mailboxes');
    }
};
