<?php

namespace App\Modules\Platform\Queries;

use App\Models\User;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\VisibilityScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The active users who hold a permission (DES-0001 amendment 2026-12-17),
 * for alerts sent by permission rather than by record, for example
 * `automation.rule_failed` to holders of `automation.rule.update`.
 *
 * A user holds the permission through a role that grants it (any scope of
 * a scoped permission), and every active Owner holds everything (DES-0003
 * A1). Deactivated users are left out. Read fresh from the database, never
 * from spatie's cached permission map, so a grant changed a moment ago
 * counts. Spatie stays inside Platform.
 */
class PermissionHolders
{
    public function __construct(private readonly PermissionRegistry $permissions) {}

    /**
     * @param  string  $permission  A permission name without a scope, for example `automation.rule.update`
     * @param  VisibilityScope|null  $scope  Of a scoped permission: only those who hold it with this scope
     * @return Collection<int, User> Ordered by id
     */
    public function activeUsersWith(string $permission, ?VisibilityScope $scope = null): Collection
    {
        $names = [$permission];
        $definition = $this->permissions->get($permission);

        if ($definition !== null && $definition->scoped) {
            $names = array_map(fn (VisibilityScope $scope): string => $definition->nameFor($scope), $scope === null ? VisibilityScope::cases() : [$scope]);
        }

        return User::query()
            ->whereNull('deactivated_at')
            ->whereHas('roles', fn (Builder $roles): Builder => $roles->where(fn (Builder $role): Builder => $role
                ->where('name', DefaultRole::Owner->value)
                ->orWhereHas('permissions', fn (Builder $granted): Builder => $granted->whereIn('name', $names))))
            ->orderBy('id')
            ->get();
    }
}
