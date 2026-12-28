<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tasks (DES-0007 "Activities", #28, K16). The owner and the creator both
 * reach a task through `own` scope, so both have the same composite index.
 * (`origin`, `origin_ref`) makes automation idempotent; a soft-deleted task
 * keeps its key, so a deleted automation task is not created again.
 * `origin_ref` is compared exactly (`utf8mb4_bin` on MySQL).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $isMysql = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);

        Schema::create('tasks', function (Blueprint $table) use ($isMysql) {
            $table->id();
            $table->string('title', 255);
            $table->string('type', 30);
            $table->text('description')->nullable();
            $table->dateTime('due_at')->nullable();
            $table->boolean('due_has_time')->default(false);
            $table->string('status', 12);
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->restrictOnDelete();
            $table->string('context_type', 100)->nullable();
            $table->unsignedBigInteger('context_id')->nullable();
            $table->foreignId('contact_id')->nullable()->index()->constrained('contacts')->restrictOnDelete();
            $table->string('origin', 100)->nullable();
            $originRef = $table->string('origin_ref', 191)->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->string('cancel_reason', 50)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'due_at', 'id']);
            $table->index(['owner_id', 'status', 'due_at', 'id']);
            $table->index(['team_id', 'status', 'due_at', 'id']);
            $table->index(['context_type', 'context_id', 'status']);
            $table->index(['created_by', 'status', 'due_at', 'id']);
            $table->unique(['origin', 'origin_ref']);

            if ($isMysql) {
                $originRef->collation('utf8mb4_bin');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
