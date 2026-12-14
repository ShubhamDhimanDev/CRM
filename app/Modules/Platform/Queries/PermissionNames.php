<?php

namespace App\Modules\Platform\Queries;

use App\Models\User;
use App\Modules\Platform\Actions\RefreshAuthorization;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Enums\DefaultRole;

/**
 * The permission names a user holds right now, shared with the frontend as
 * the `auth.permissions` once prop (ADR-0009 section 5, DES-0003 A10) so
 * pages can hide buttons; the server stays authoritative.
 *
 * Matches the Platform gate: only names declared in the permission registry
 * count, names of disabled modules are left out, and the active Owner holds
 * every declared name of the enabled modules.
 */
class PermissionNames
{
    public function __construct(
        private readonly PermissionRegistry $permissions,
        private readonly ModuleRegistry $modules,
        private readonly RefreshAuthorization $refreshAuthorization,
    ) {}

    /**
     * @return list<string> Sorted permission names
     */
    public function forUser(User $user): array
    {
        $names = DefaultRole::isActiveOwner($user)
            ? $this->permissions->names()
            : $user->getAllPermissions()->pluck('name')->all();

        $names = array_values(array_filter(
            $names,
            fn (mixed $name): bool => is_string($name) && $this->isEffective($name),
        ));

        sort($names);

        return $names;
    }

    /**
     * The once-prop key of the user's permission names: it changes with the
     * authorization version (bumped by every role, grant, team or module
     * change), so the client reloads the names on its next request.
     */
    public function onceKey(User $user): string
    {
        return "auth.permissions.{$user->id}.{$this->refreshAuthorization->version()}";
    }

    private function isEffective(string $name): bool
    {
        $module = $this->permissions->moduleOf($name);

        return $module !== null && (! $this->modules->has($module) || $this->modules->isEnabled($module));
    }
}
