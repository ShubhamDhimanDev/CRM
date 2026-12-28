<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Invoices (DES-0011 "Billing"). A draft has no number; number, dates, seller
 * and customer are set when it is issued and never change after that.
 * (`origin`, `origin_ref`) allows one automatic invoice per deal and is
 * compared exactly (`utf8mb4_bin` on MySQL). `balance_due` is `total` less
 * `amount_paid`, and negative when too much was paid.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $isMysql = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);

        Schema::create('invoices', function (Blueprint $table) use ($isMysql) {
            $table->id();
            $table->string('number', 50)->nullable()->unique();
            $table->foreignId('deal_id')->constrained('deals')->restrictOnDelete();
            $table->foreignId('quote_id')->nullable()->index()->constrained('quotes')->restrictOnDelete();
            $table->foreignId('contact_id')->constrained('contacts')->restrictOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->restrictOnDelete();
            $table->string('status', 16);
            $table->string('origin', 100)->nullable();
            $originRef = $table->string('origin_ref', 191)->nullable();
            $table->boolean('needs_review')->default(false);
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
            $table->decimal('amount_paid', 19, 4)->default(0);
            $table->decimal('balance_due', 19, 4)->default(0);
            $table->date('issue_date')->nullable();
            $table->date('due_date')->nullable();
            $table->string('title', 100)->nullable();
            $table->json('seller')->nullable();
            $table->json('customer')->nullable();
            $table->text('notes')->nullable();
            $table->string('pdf_path', 255)->nullable();
            $table->dateTime('issued_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('viewed_at')->nullable();
            $table->dateTime('overdue_at')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('voided_at')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->foreignId('issued_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->foreignId('voided_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['deal_id', 'status']);
            $table->index(['contact_id', 'id']);
            $table->index(['owner_id', 'status', 'created_at', 'id']);
            $table->index(['team_id', 'status', 'created_at', 'id']);
            $table->index(['status', 'due_date', 'id']);
            $table->index(['issue_date', 'id']);
            $table->unique(['origin', 'origin_ref']);

            if ($isMysql) {
                $originRef->collation('utf8mb4_bin');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
