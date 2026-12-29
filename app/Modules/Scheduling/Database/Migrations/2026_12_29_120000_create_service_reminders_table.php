<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When something of a customer, such as a vehicle, is due for its next
 * service (DES-0028). It is an asset of the contact's company, or else named
 * by `label` and told apart by `vehicle_key`.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('service_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('contacts')->restrictOnDelete();
            $table->foreignId('company_asset_id')->nullable()->constrained('company_assets')->restrictOnDelete();
            $table->foreignId('booking_id')->nullable()->index()->constrained('bookings')->restrictOnDelete();
            $table->string('vehicle_key', 100)->nullable();
            $table->string('label', 255)->nullable();
            $table->date('serviced_on')->nullable();
            $table->date('due_on');
            $table->string('status', 12);
            $table->dateTime('reminded_at')->nullable();
            $table->dateTime('call_planned_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['status', 'due_on', 'id']);
            $table->index(['contact_id', 'status', 'due_on']);
            $table->index(['company_asset_id', 'status', 'due_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_reminders');
    }
};
