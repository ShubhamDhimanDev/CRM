<?php

namespace App\Modules\Assistant\Actions;

use Illuminate\Support\Facades\Date;
use Laravel\Passport\Passport;

/**
 * Deletes the clients that registered to connect but that nobody signed in
 * to: anyone may register one, so they would pile up. Only clients between two
 * and five days old are looked at, because `passport:purge` keeps codes and
 * tokens for seven days: an older client without any may have been in use.
 */
class DeleteUnusedClients
{
    public function handle(): int
    {
        return (int) Passport::client()->newQuery()
            ->whereNull('owner_id')
            ->whereBetween('created_at', [Date::now()->subDays(5), Date::now()->subDays(2)])
            ->whereNotIn('id', Passport::token()->newQuery()->select('client_id'))
            ->whereNotIn('id', Passport::authCode()->newQuery()->select('client_id'))
            ->delete();
    }
}
