<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Links that let a customer open a document without signing in (DES-0009
 * T8). The token is found by its hash, compared exactly (`utf8mb4_bin` on
 * MySQL), and kept encrypted so that the same link can be sent again.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $isMysql = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);

        Schema::create('public_links', function (Blueprint $table) use ($isMysql) {
            $table->id();
            $table->string('purpose', 50);
            $table->string('subject_type', 100);
            $table->unsignedBigInteger('subject_id');
            $tokenHash = $table->char('token_hash', 64)->unique();
            $table->text('token');
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->dateTime('first_viewed_at')->nullable();
            $table->dateTime('last_viewed_at')->nullable();
            $table->unsignedInteger('view_count')->default(0);
            $table->timestamps();

            $table->index(['subject_type', 'subject_id', 'purpose']);

            if ($isMysql) {
                $tokenHash->collation('utf8mb4_bin');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('public_links');
    }
};
