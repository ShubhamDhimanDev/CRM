<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Refunds made at the gateway (DES-0011 V7, V13), noted for the accounts
 * team. They change no balance. `external_id` is compared exactly
 * (`utf8mb4_bin` on MySQL).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $isMysql = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);

        Schema::create('payment_refunds', function (Blueprint $table) use ($isMysql) {
            $table->id();
            $table->foreignId('payment_id')->index()->constrained('payments')->restrictOnDelete();
            $table->string('gateway', 50);
            $externalId = $table->string('external_id', 191);
            $table->decimal('amount', 19, 4);
            $table->char('currency', 3);
            $table->dateTime('detected_at');
            $table->foreignId('acknowledged_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->dateTime('acknowledged_at')->nullable();
            $table->timestamps();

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
        Schema::dropIfExists('payment_refunds');
    }
};
