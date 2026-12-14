<?php

namespace App\Modules\Platform\Listeners;

use App\Modules\Platform\Contracts\Settings;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Events\TransactionRolledBack;

/**
 * Drops memoised settings when a transaction rolls back (REV-0005 finding 1):
 * values read inside the transaction may never have been committed. The
 * shared cache needs nothing, because the reader writes it only after commit.
 */
class ForgetSettingsOnRollback
{
    public function __construct(private readonly Application $app) {}

    public function handle(TransactionRolledBack $event): void
    {
        if (! $this->app->resolved(Settings::class)) {
            return;
        }

        $this->app->make(Settings::class)->forgetMemoised();
    }
}
