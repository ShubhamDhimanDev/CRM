<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a technician records on a job (DES-0022): ticked checklist items,
 * photos and the customer's signature. The images are files on the private
 * disk; the tables hold their paths.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('booking_checklist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('label', 200);
            $table->dateTime('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['booking_id', 'position']);
        });

        Schema::create('booking_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->index()->constrained('bookings')->cascadeOnDelete();
            $table->string('path', 255);
            $table->string('thumbnail_path', 255);
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->foreignId('uploaded_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->string('signature_path', 255)->nullable()->after('completion_note');
            $table->string('signed_by_name', 150)->nullable()->after('signature_path');
            $table->string('signature_statement', 500)->nullable()->after('signed_by_name');
            $table->dateTime('signed_at')->nullable()->after('signature_statement');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['signature_path', 'signed_by_name', 'signature_statement', 'signed_at']);
        });
        Schema::dropIfExists('booking_photos');
        Schema::dropIfExists('booking_checklist_items');
    }
};
