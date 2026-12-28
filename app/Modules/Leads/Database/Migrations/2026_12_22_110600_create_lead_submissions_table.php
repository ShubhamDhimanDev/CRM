<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every inbound attempt (DES-0007 "Leads", K8): form posts, ad-platform leads,
 * manual entries and import rows, with what became of each. (`source_id`,
 * `external_id`) makes ad-platform leads idempotent; several rows may have no
 * external id. `external_id` is compared exactly (`utf8mb4_bin` on MySQL).
 * Rejected rows are pruned after 30 days, others after 365.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $isMysql = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);

        Schema::create('lead_submissions', function (Blueprint $table) use ($isMysql) {
            $table->id();
            $table->foreignId('source_id')->constrained('lead_sources')->restrictOnDelete();
            $externalId = $table->string('external_id', 191)->nullable();
            $table->string('status', 20);
            $table->foreignId('deal_id')->nullable()->index()->constrained('deals')->restrictOnDelete();
            $table->json('payload');
            $table->string('rejection', 255)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->dateTime('received_at');
            $table->dateTime('processed_at')->nullable();

            $table->unique(['source_id', 'external_id']);
            $table->index(['source_id', 'received_at']);
            $table->index(['status', 'received_at']);

            if ($isMysql) {
                $externalId->collation('utf8mb4_bin');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lead_submissions');
    }
};
