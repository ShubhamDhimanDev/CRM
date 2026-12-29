<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What was spent on ads (DES-0024 "Ad spend", #62). `channel` is a key of the
 * `leads.channels` settings, so it has no foreign key. `campaign_key` is the
 * campaign as it is compared (`utf8mb4_bin` on MySQL), and empty for spend on
 * no campaign in particular, because a unique index takes any number of NULLs.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $isMysql = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);

        Schema::create('ad_spends', function (Blueprint $table) use ($isMysql) {
            $table->id();
            $table->date('first_day');
            $table->date('last_day');
            $table->string('channel', 50);
            $table->string('campaign', 255)->nullable();
            $campaignKey = $table->string('campaign_key', 255)->default('');
            $table->decimal('amount', 19, 4);
            $table->string('note', 500)->nullable();
            $table->string('import_key', 100)->nullable();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['channel', 'campaign_key', 'first_day', 'last_day']);
            $table->index(['first_day', 'last_day']);

            if ($isMysql) {
                $campaignKey->collation('utf8mb4_bin');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ad_spends');
    }
};
