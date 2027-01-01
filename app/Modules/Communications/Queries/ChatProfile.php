<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Models\Chat;

/**
 * What the CRM knows of somebody who writes in a messaging app that does not
 * name them in every message, so an adapter asks for the name only once.
 */
class ChatProfile
{
    public function isNamed(string $channel, string $accountId, string $customerId): bool
    {
        return Chat::query()
            ->where('channel', $channel)
            ->where('account_id', $accountId)
            ->where('customer_id', $customerId)
            ->whereNotNull('profile_name')
            ->exists();
    }
}
