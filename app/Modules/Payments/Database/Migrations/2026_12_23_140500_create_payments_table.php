<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payments on invoices (DES-0011 "Payments"), by hand or from a gateway. The
 * unique (`gateway`, `external_id`) keeps a repeated webhook from recording a
 * payment twice; `external_id` is compared exactly (`utf8mb4_bin` on MySQL).
 * Never deleted; a payment entered by mistake is reversed.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $isMysql = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);

        Schema::create('payments', function (Blueprint $table) use ($isMysql) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->restrictOnDelete();
            $table->foreignId('checkout_id')->nullable()->index()->constrained('payment_checkouts')->restrictOnDelete();
            $table->string('method', 20);
            $table->string('gateway', 50)->nullable();
            $externalId = $table->string('external_id', 191)->nullable();
            $table->decimal('amount', 19, 4);
            $table->char('currency', 3);
            $table->string('status', 12);
            $table->dateTime('paid_at');
            $table->string('reference', 255)->nullable();
            $table->string('note', 1000)->nullable();
            $table->foreignId('recorded_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->dateTime('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->string('reverse_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['invoice_id', 'status']);
            $table->index(['paid_at', 'id']);
            $table->unique(['gateway', 'external_id']);

            if ($isMysql) {
                $externalId->collation('utf8mb4_bin');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
