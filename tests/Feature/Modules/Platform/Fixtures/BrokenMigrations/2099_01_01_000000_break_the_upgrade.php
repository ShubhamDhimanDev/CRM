<?php

use Illuminate\Database\Migrations\Migration;

/**
 * A migration that always fails, for the install and upgrade tests.
 */
return new class extends Migration
{
    public function up(): void
    {
        throw new RuntimeException('Migration broke.');
    }
};
