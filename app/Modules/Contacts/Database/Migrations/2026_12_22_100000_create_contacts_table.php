<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contacts (DES-0007 "Contacts", K5, K6): scoped by owner and team, one email
 * and one phone each with a normalised, indexed copy. Scope indexes end with
 * the list sort (`created_at`, `id`). The FULLTEXT index on `display_name`
 * exists only on MySQL; SQLite searches with LIKE.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('first_name', 100)->default('');
            $table->string('last_name', 100)->nullable();
            $table->string('display_name', 255);
            $table->string('email', 255)->nullable();
            $table->string('email_normalized', 255)->nullable()->index();
            $table->string('phone', 40)->nullable();
            $table->string('phone_e164', 16)->nullable()->index();
            $table->string('address_line1', 255)->nullable();
            $table->string('address_line2', 255)->nullable();
            $table->string('locality', 100)->nullable();
            $table->string('region', 100)->nullable();
            $table->string('postcode', 20)->nullable();
            $table->char('country_code', 2)->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->restrictOnDelete();
            $table->foreignId('merged_into_id')->nullable()->index()->constrained('contacts')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['display_name', 'id']);
            $table->index(['owner_id', 'created_at', 'id']);
            $table->index(['team_id', 'created_at', 'id']);
            $table->index(['created_at', 'id']);

            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $table->fullText('display_name');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('contacts');
    }
};
