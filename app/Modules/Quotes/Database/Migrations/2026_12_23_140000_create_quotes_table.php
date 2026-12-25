<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quotes (DES-0009 "Quotes"). Currency and tax setup are copied when the
 * quote is made; the totals are rounded to the currency's minor units.
 * `issue_date` and `valid_until` are set when it is sent. Never deleted, so
 * every number stays explained.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->string('number', 50)->unique();
            $table->foreignId('deal_id')->constrained('deals')->restrictOnDelete();
            $table->foreignId('contact_id')->index()->constrained('contacts')->restrictOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->restrictOnDelete();
            $table->string('status', 12);
            $table->string('title', 255)->nullable();
            $table->date('issue_date')->nullable();
            $table->date('valid_until')->nullable();
            $table->char('currency', 3);
            $table->boolean('prices_include_tax');
            $table->string('tax_rounding', 12);
            $table->string('discount_type', 10)->nullable();
            $table->decimal('discount_value', 19, 4)->nullable();
            $table->decimal('subtotal', 19, 4)->default(0);
            $table->decimal('discount_total', 19, 4)->default(0);
            $table->decimal('net_total', 19, 4)->default(0);
            $table->decimal('tax_total', 19, 4)->default(0);
            $table->decimal('total', 19, 4)->default(0);
            $table->text('intro')->nullable();
            $table->text('terms')->nullable();
            $table->string('pdf_path', 255)->nullable();
            $table->foreignId('revised_from_id')->nullable()->index()->constrained('quotes')->restrictOnDelete();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('accepted_at')->nullable();
            $table->dateTime('superseded_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('accepted_name', 255)->nullable();
            $table->string('accepted_ip', 45)->nullable();
            $table->string('accepted_user_agent', 255)->nullable();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['deal_id', 'status']);
            $table->index(['owner_id', 'status', 'created_at', 'id']);
            $table->index(['team_id', 'status', 'created_at', 'id']);
            $table->index(['status', 'created_at', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quotes');
    }
};
