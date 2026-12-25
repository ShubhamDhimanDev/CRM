<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The record a message was written for, for example the quote it carries, so
 * the page of that record can show what became of its email.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('customer_messages', function (Blueprint $table) {
            $table->string('about_type', 100)->nullable()->after('context_id');
            $table->unsignedBigInteger('about_id')->nullable()->after('about_type');
            $table->index(['about_type', 'about_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customer_messages', function (Blueprint $table) {
            $table->dropIndex(['about_type', 'about_id', 'id']);
            $table->dropColumn(['about_type', 'about_id']);
        });
    }
};
