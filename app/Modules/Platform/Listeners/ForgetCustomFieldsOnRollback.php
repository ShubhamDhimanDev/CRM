<?php

namespace App\Modules\Platform\Listeners;

use App\Modules\Platform\Contracts\CustomFields;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Events\TransactionRolledBack;

/**
 * Drops memoised custom field definitions when a transaction rolls back:
 * definitions read inside the transaction may never have been committed.
 * The shared cache needs nothing, because it is written only after commit.
 */
class ForgetCustomFieldsOnRollback
{
    public function __construct(private readonly Application $app) {}

    public function handle(TransactionRolledBack $event): void
    {
        if (! $this->app->resolved(CustomFields::class)) {
            return;
        }

        $this->app->make(CustomFields::class)->forgetMemoised();
    }
}
