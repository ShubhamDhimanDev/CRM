<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who does not want follow-up emails (DES-0025). It holds for the contact and
 * for the address, which is kept as a hash only, so it still counts when the
 * same person is entered again.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('marketing_opt_outs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('contacts')->restrictOnDelete();
            $table->char('address_hash', 64)->nullable()->index();
            $table->foreignId('customer_message_id')->nullable()->constrained('customer_messages')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('marketing_opt_outs');
    }
};
