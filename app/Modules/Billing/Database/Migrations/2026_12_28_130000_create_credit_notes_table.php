<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Credit notes on issued invoices (DES-0023). Like an invoice, one never
 * changes after it was issued: it keeps its number and its copies of seller
 * and customer, and can only be voided. A line credits a part of one line of
 * the invoice. On the invoice, `credited_total` adds up the credit notes that
 * count and `refunded_total` the refunds, which Payments knows.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('credited_total', 19, 4)->default(0)->after('amount_paid');
            $table->decimal('refunded_total', 19, 4)->default(0)->after('credited_total');
        });

        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->string('number', 50)->unique();
            $table->foreignId('invoice_id')->index()->constrained('invoices')->restrictOnDelete();
            $table->foreignId('contact_id')->constrained('contacts')->restrictOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->restrictOnDelete();
            $table->string('status', 16);
            $table->char('currency', 3);
            $table->string('reason', 500);
            $table->decimal('net_total', 19, 4);
            $table->decimal('tax_total', 19, 4);
            $table->decimal('total', 19, 4);
            $table->date('issue_date');
            $table->string('title', 100);
            $table->json('seller');
            $table->json('customer');
            $table->string('pdf_path', 255)->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('voided_at')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->foreignId('issued_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->foreignId('voided_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['contact_id', 'id']);
            $table->index(['owner_id', 'created_at', 'id']);
            $table->index(['team_id', 'created_at', 'id']);
            $table->index(['issue_date', 'id']);
        });

        Schema::create('credit_note_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credit_note_id')->constrained('credit_notes')->cascadeOnDelete();
            $table->foreignId('invoice_line_id')->index()->constrained('invoice_lines')->restrictOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->string('sku', 64)->nullable();
            $table->text('description');
            $table->string('tax_rate_key', 64);
            $table->string('tax_name', 100);
            $table->decimal('tax_percent', 7, 4);
            $table->decimal('net', 19, 4);
            $table->decimal('tax', 19, 4);
            $table->decimal('total', 19, 4);
            $table->timestamps();

            $table->index(['credit_note_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('credit_note_lines');
        Schema::dropIfExists('credit_notes');

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['credited_total', 'refunded_total']);
        });
    }
};
