<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Products and services (DES-0009 "Catalogue"). Prices keep four decimals
 * and are in the install currency. `tax_rate_key` names a rate of the
 * `platform.tax` settings, so it has no foreign key; null means the default
 * rate (DES-0002 P2). `sku_normalized` is compared exactly (`utf8mb4_bin` on
 * MySQL). The FULLTEXT index on `name` exists only on MySQL.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $isMysql = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);

        Schema::create('catalogue_items', function (Blueprint $table) use ($isMysql) {
            $table->id();
            $table->string('type', 10);
            $table->string('sku', 64)->nullable();
            $skuNormalized = $table->string('sku_normalized', 64)->nullable()->unique();
            $table->string('name', 255);
            $table->text('description')->nullable();
            $table->string('unit', 20)->nullable();
            $table->decimal('cost_price', 19, 4)->nullable();
            $table->decimal('sell_price', 19, 4);
            $table->string('tax_rate_key', 64)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['type', 'name']);
            $table->index(['name', 'id']);

            if ($isMysql) {
                $skuNormalized->collation('utf8mb4_bin');
                $table->fullText('name');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('catalogue_items');
    }
};
