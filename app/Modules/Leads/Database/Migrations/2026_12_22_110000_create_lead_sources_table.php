<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where leads come from (DES-0007 "Leads", K18): forms, ad platforms, manual
 * entry and imports. `public_key` is the form key the capture endpoint and
 * embed script use; it is compared exactly (`utf8mb4_bin` on MySQL). Sources
 * start inactive; archived, never deleted.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $isMysql = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);

        Schema::create('lead_sources', function (Blueprint $table) use ($isMysql) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('name', 100);
            $table->string('type', 20);
            $publicKey = $table->string('public_key', 64)->nullable()->unique();
            $table->foreignId('pipeline_id')->nullable()->index()->constrained('pipelines')->restrictOnDelete();
            $table->json('field_map')->nullable();
            $table->json('options')->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            if ($isMysql) {
                $publicKey->collation('utf8mb4_bin');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lead_sources');
    }
};
