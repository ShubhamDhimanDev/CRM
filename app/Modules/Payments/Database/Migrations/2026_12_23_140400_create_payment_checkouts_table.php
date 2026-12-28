<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Visits to a gateway's payment page (DES-0011 "Payments"). The row is saved
 * before the gateway is called, so `external_id` comes later; it is compared
 * exactly (`utf8mb4_bin` on MySQL).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $isMysql = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);

        Schema::create('payment_checkouts', function (Blueprint $table) use ($isMysql) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->restrictOnDelete();
            $table->string('gateway', 50);
            $externalId = $table->string('external_id', 191)->nullable();
            $table->decimal('amount', 19, 4);
            $table->char('currency', 3);
            $table->string('status', 12);
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();

            $table->index(['invoice_id', 'status']);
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
        Schema::dropIfExists('payment_checkouts');
    }
};
