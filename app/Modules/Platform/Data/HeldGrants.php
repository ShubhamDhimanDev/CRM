<?php

namespace App\Modules\Platform\Data;

use App\Modules\Platform\Enums\VisibilityScope;

/**
 * What the actor of an access Action holds, read fresh from the database
 * inside the authorization lock (DES-0003 amendment 2026-12-14, "Actor's
 * grants" and D8). Built by `Policies\AccessRules::actor()`.
 *
 * Module state is ignored: grants are data. An active Owner holds everything.
 */
final readonly class HeldGrants
{
    /**
     * @param  int  $actorId  The acting user's id
     * @param  bool  $isOwner  Whether the actor is an active Owner
     * @param  list<int>  $roleIds  The roles the actor holds
     * @param  list<string>  $permissionNames  The union of the stored permission names of those roles
     * @param  array<string, VisibilityScope>  $widestScopes  For each declared scoped ability the actor holds, the widest scope they hold
     * @param  string  $action  The Action the actor is running, for the refusal log
     */
    public function __construct(
        public int $actorId,
        public bool $isOwner,
        public array $roleIds,
        public array $permissionNames,
        public array $widestScopes = [],
        public string $action = '',
    ) {}

    /**
     * Whether the permission is within the actor's grants: an unscoped (or
     * undeclared) name by name, a scoped name when the actor holds the same
     * ability at the same or a wider scope.
     */
    public function covers(string $permissionName): bool
    {
        if ($this->isOwner || in_array($permissionName, $this->permissionNames, true)) {
            return true;
        }

        $lastDot = strrpos($permissionName, '.');

        if ($lastDot === false) {
            return false;
        }

        $scope = VisibilityScope::tryFrom(substr($permissionName, $lastDot + 1));
        $heldScope = $this->widestScopes[substr($permissionName, 0, $lastDot)] ?? null;

        return $scope !== null && $heldScope !== null && ! $scope->isWiderThan($heldScope);
    }

    /**
     * Whether the actor holds the role.
     */
    public function holdsRole(int $roleId): bool
    {
        return in_array($roleId, $this->roleIds, true);
    }
}
