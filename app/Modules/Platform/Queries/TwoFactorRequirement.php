<?php

namespace App\Modules\Platform\Queries;

use App\Models\User;
use App\Modules\Platform\Models\Role;
use Laravel\Fortify\Features;

/**
 * Whether a user must have two-factor login because of a role they hold
 * (DES-0003 "2FA per role", TASK-0141). Several roles add up: one that
 * requires it is enough.
 *
 * Only the authenticator app counts. A passkey does not: its user can still
 * sign in with the password alone.
 */
class TwoFactorRequirement
{
    public function appliesTo(User $user): bool
    {
        return Features::canManageTwoFactorAuthentication()
            && $user->roles->contains(fn (mixed $role): bool => $role instanceof Role && $role->requires_two_factor);
    }

    /**
     * Whether the user still has to set it up.
     */
    public function isUnmetBy(User $user): bool
    {
        return ! $user->hasEnabledTwoFactorAuthentication() && $this->appliesTo($user);
    }
}
