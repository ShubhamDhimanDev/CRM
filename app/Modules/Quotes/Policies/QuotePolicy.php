<?php

namespace App\Modules\Quotes\Policies;

use App\Models\User;
use App\Modules\Platform\Contracts\RecordVisibility;
use App\Modules\Quotes\Models\Quote;

/**
 * Record checks for quotes (ADR-0009, DES-0009 "Authorization & tenancy"):
 * each scoped permission at the user's scope. Whether the status allows a
 * change is up to the Actions.
 */
class QuotePolicy
{
    public function __construct(private readonly RecordVisibility $visibility) {}

    public function view(User $user, Quote $quote): bool
    {
        return $this->visibility->allows($user, Quote::VIEW_PERMISSION, $quote);
    }

    public function update(User $user, Quote $quote): bool
    {
        return $this->visibility->allows($user, Quote::UPDATE_PERMISSION, $quote);
    }

    public function send(User $user, Quote $quote): bool
    {
        return $this->visibility->allows($user, Quote::SEND_PERMISSION, $quote);
    }
}
