<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Companies with their payment terms, and what they own, such as vehicles
 * (DES-0026). A contact works for at most one company. Without
 * `payment_due_days` the payment terms of the settings apply; without
 * `credit_limit` there is no limit. The FULLTEXT index exists only on MySQL.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $isMysql = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);

        Schema::create('companies', function (Blueprint $table) use ($isMysql) {
            $table->id();
            $table->string('name', 255);
            $table->string('business_number', 50)->nullable()->index();
            $table->string('email', 255)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('address_line1', 255)->nullable();
            $table->string('address_line2', 255)->nullable();
            $table->string('locality', 100)->nullable();
            $table->string('region', 100)->nullable();
            $table->string('postcode', 20)->nullable();
            $table->char('country_code', 2)->nullable();
            $table->unsignedSmallInteger('payment_due_days')->nullable();
            $table->decimal('credit_limit', 19, 4)->nullable();
            $table->boolean('is_on_hold')->default(false);
            $table->string('hold_reason', 255)->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['name', 'id']);
            $table->index(['owner_id', 'name', 'id']);
            $table->index(['team_id', 'name', 'id']);
            $table->index(['created_at', 'id']);

            if ($isMysql) {
                $table->fullText('name');
            }
        });

        Schema::create('company_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('identifier', 50);
            $table->string('name', 150)->nullable();
            $table->string('notes', 1000)->nullable();
            $table->dateTime('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'identifier']);
            $table->index('identifier');
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->index()->constrained('companies')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropForeign(['company_id']);
            $table->dropIndex(['company_id']);
            $table->dropColumn('company_id');
        });

        Schema::dropIfExists('company_assets');
        Schema::dropIfExists('companies');
    }
};
