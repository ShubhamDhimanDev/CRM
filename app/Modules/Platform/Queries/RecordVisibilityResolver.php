<?php

namespace App\Modules\Platform\Queries;

use App\Models\User;
use App\Modules\Platform\Contracts\HasVisibility;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Contracts\RecordVisibility;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\VisibilityScope;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Platform's `RecordVisibility` (ADR-0009 section 4, DES-0003 "Record
 * visibility"). Scopes come from the user's roles through spatie's cached
 * permission map, like the Platform gate: the widest scope across all roles
 * wins, the active Owner reaches everything, and abilities of a switched-off
 * module reach nothing (A1). Team ids come from the cached `TeamTree`.
 */
class RecordVisibilityResolver implements RecordVisibility
{
    public function __construct(
        private readonly PermissionRegistry $permissions,
        private readonly ModuleRegistry $modules,
        private readonly TeamTree $teamTree,
    ) {}

    public function scopeFor(User $user, string $permission): ?VisibilityScope
    {
        $definition = $this->permissions->get($permission);

        if ($definition === null || ! $definition->scoped) {
            throw new InvalidArgumentException(
                "[{$permission}] is not a registered scoped permission; pass the ability without its scope, for example `pipelines.deal.view`."
            );
        }

        $module = $definition->module();

        if ($this->modules->has($module) && ! $this->modules->isEnabled($module)) {
            return null;
        }

        if ($user->deactivated_at !== null) {
            return null;
        }

        if (DefaultRole::isActiveOwner($user)) {
            return VisibilityScope::All;
        }

        return VisibilityScope::widest(array_filter(
            VisibilityScope::cases(),
            fn (VisibilityScope $scope): bool => $user->checkPermissionTo($definition->nameFor($scope)),
        ));
    }

    public function permits(User $user, string $permission): bool
    {
        if ($this->permissions->get($permission)?->scoped === true) {
            return $this->scopeFor($user, $permission) !== null;
        }

        return $user->can($permission);
    }

    public function allows(User $user, string $permission, Model&HasVisibility $record): bool
    {
        return match ($this->scopeFor($user, $permission)) {
            null => false,
            VisibilityScope::All => true,
            VisibilityScope::Own => $this->owns($user, $record),
            VisibilityScope::Team => $this->owns($user, $record) || $this->inVisibleTeam($user, $record),
        };
    }

    public function visibleTeamIds(User $user): array
    {
        return $this->teamTree->visibleTeamIds($user->id);
    }

    private function owns(User $user, Model&HasVisibility $record): bool
    {
        foreach ($record->visibilityOwnerColumns() as $column) {
            $ownerId = $record->getAttribute($column);

            if (is_numeric($ownerId) && (int) $ownerId === $user->id) {
                return true;
            }
        }

        return false;
    }

    private function inVisibleTeam(User $user, Model&HasVisibility $record): bool
    {
        $column = $record->visibilityTeamColumn();
        $teamId = $column === null ? null : $record->getAttribute($column);

        return is_numeric($teamId) && in_array((int) $teamId, $this->visibleTeamIds($user), true);
    }
}
