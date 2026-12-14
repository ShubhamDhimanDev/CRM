<?php

namespace App\Modules\Platform\Policies;

use App\Models\User;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Enums\DefaultRole;

/**
 * Platform's one `Gate::before` rule (DES-0003 A1, "Gate order").
 *
 * Steps, in order:
 *
 * 1. Deny abilities of disabled modules (added by TASK-0018, before the Owner rule).
 * 2. Allow the active Owner every ability.
 * 3. Answer registered permission names from the user's roles (spatie's
 *    cached map; users hold no direct permissions).
 * 4. Otherwise return null, so policies decide.
 *
 * Spatie's own gate hook is off (`permission.register_permission_check_method`),
 * so a permission stored in the database but not declared in code grants nothing.
 */
class PermissionGate
{
    public function __construct(private PermissionRegistry $registry) {}

    public function before(User $user, string $ability): ?bool
    {
        if (DefaultRole::isActiveOwner($user)) {
            return true;
        }

        if ($this->registry->has($ability)) {
            return $user->checkPermissionTo($ability);
        }

        return null;
    }
}
