<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What is in the accounting system (DES-0035). `accounting_links` names each
 * record there, per organisation; `external_id` is empty while it is not
 * known whether creating it worked. `accounting_invoices` holds how the last
 * try for an invoice ended.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('accounting_links', function (Blueprint $table) {
            $table->id();
            $table->string('system', 50);
            $table->string('organisation_id', 64);
            $table->string('type', 20);
            $table->unsignedBigInteger('record_id');
            $table->unsignedBigInteger('credit_note_id')->default(0);
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->cascadeOnDelete();
            $table->string('external_id', 64)->nullable();
            $table->decimal('amount', 19, 4)->nullable();
            $table->boolean('is_own')->default(true);
            $table->char('fingerprint', 64)->nullable();
            $table->unsignedInteger('refusals')->default(0);
            $table->timestamps();

            $table->unique(['system', 'organisation_id', 'type', 'record_id', 'credit_note_id'], 'accounting_links_record_unique');
        });

        Schema::create('accounting_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->unique()->constrained('invoices')->cascadeOnDelete();
            $table->string('system', 50);
            $table->string('organisation_id', 64);
            $table->string('status', 16);
            $table->string('message', 500)->nullable();
            $table->dateTime('checked_at');
            $table->dateTime('synced_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'checked_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('accounting_invoices');
        Schema::dropIfExists('accounting_links');
    }
};
