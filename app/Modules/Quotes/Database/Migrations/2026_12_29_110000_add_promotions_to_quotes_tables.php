<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The promotion behind a discount of a quote or of one of its lines
 * (DES-0027). The discount itself is stored like one entered by hand; the
 * name is a copy, so a later change of the promotion changes nothing.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->boolean('applies_promotions')->default(true)->after('discount_value');
            $table->foreignId('promotion_id')->nullable()->after('applies_promotions')->index()->constrained('catalogue_promotions')->restrictOnDelete();
            $table->string('promotion_name', 100)->nullable()->after('promotion_id');
        });

        Schema::table('quote_lines', function (Blueprint $table) {
            $table->foreignId('promotion_id')->nullable()->after('discount_value')->index()->constrained('catalogue_promotions')->restrictOnDelete();
            $table->string('promotion_name', 100)->nullable()->after('promotion_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['quote_lines' => [], 'quotes' => ['applies_promotions']] as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($columns) {
                $table->dropForeign(['promotion_id']);
                $table->dropIndex(['promotion_id']);
                $table->dropColumn([...$columns, 'promotion_id', 'promotion_name']);
            });
        }
    }
};
