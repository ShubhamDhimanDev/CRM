<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The jobs booked for deals (DES-0010). Owner and team come from the deal and
 * scope the record; the technician reaches it as well. Times are UTC and lie
 * on one local day, `local_date`. Cancelled, never deleted (B6).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained('deals')->restrictOnDelete();
            $table->foreignId('contact_id')->index()->constrained('contacts')->restrictOnDelete();
            $table->foreignId('technician_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->restrictOnDelete();
            $table->string('status', 12);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->date('local_date');
            $table->string('address_line1', 255)->nullable();
            $table->string('address_line2', 255)->nullable();
            $table->string('locality', 100)->nullable();
            $table->string('postcode', 20)->nullable();
            $table->text('notes')->nullable();
            $table->text('completion_note')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('completed_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->foreignId('cancelled_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->string('cancel_reason', 255)->nullable();
            $table->unsignedSmallInteger('reschedule_count')->default(0);
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['deal_id', 'status']);
            $table->index(['technician_id', 'status', 'starts_at']);
            $table->index(['owner_id', 'starts_at', 'id']);
            $table->index(['team_id', 'starts_at', 'id']);
            $table->index(['status', 'starts_at', 'id']);
            $table->index(['starts_at', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
