<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\VisibilityScope;
use App\Modules\Platform\Models\Permission;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Policies\AccessRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves a role's column of the permission matrix (DES-0003 "Roles", A3).
 *
 * `$grants` holds only the rows being saved, keyed by declared permission
 * name: `true`/`false` for an unscoped permission, a `VisibilityScope` or null
 * (none) for a scoped one. Rows left out are not touched, so the grants of
 * modules hidden from the matrix (disabled modules) are kept. A role keeps at
 * most one scope per scoped ability.
 *
 * Audited as `platform.role.permissions_changed` with the changed rows only.
 * Rules enforced here, so they bind every caller (DES-0003 amendment
 * 2026-12-14): the Owner role's column is read-only (the gate allows the
 * Owner everything); the actor needs `platform.role.update`, read fresh, and
 * an active account (D1, D8); a non-Owner does not change a role they hold
 * (D4), a privileged role or an access-management row (D2), and grants or
 * removes only permissions within their own grants, at the same or a
 * narrower scope, on roles within them (D3). Everything is decided inside the
 * authorization lock.
 */
class UpdateRolePermissions
{
    public function __construct(
        private PermissionRegistry $registry,
        private RecordAudit $recordAudit,
        private RefreshAuthorization $refreshAuthorization,
        private AccessRules $accessRules,
    ) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work such as a pack
     * @param  array<string, bool|VisibilityScope|null>  $grants
     *
     * @throws AuthorizationException when the delegation limits refuse the change
     * @throws ValidationException when the role is the Owner role, a row is unknown or has the wrong kind of value, or a row is beyond the actor's grants
     */
    public function handle(?User $actor, Role $role, array $grants): void
    {
        if ($role->name === DefaultRole::Owner->value) {
            throw ValidationException::withMessages([
                'permissions' => __('The Owner role is allowed everything; its permissions cannot be changed.'),
            ]);
        }

        $definitions = $this->definitionsFor($grants);

        DB::transaction(function () use ($actor, $role, $grants, $definitions): void {
            $this->accessRules->lock();
            $actorGrants = $this->accessRules->actor($actor, 'platform.role.update', self::class);
            $role->refresh();

            if ($actorGrants !== null) {
                $this->accessRules->ensureCanManageRole($actorGrants, $role);
            }

            $held = Permission::query()
                ->whereHas('roles', fn (Builder $roles) => $roles->whereKey($role->id))
                ->get()
                ->map(fn (Permission $permission): string => $permission->name)
                ->all();
            $before = [];
            $after = [];
            $grant = [];
            $revoke = [];

            foreach ($definitions as $name => $definition) {
                $current = $this->currentValue($definition, $held);
                $wanted = $grants[$name];

                if ($current === $wanted) {
                    continue;
                }

                $before[$name] = $current instanceof VisibilityScope ? $current->value : $current;
                $after[$name] = $wanted instanceof VisibilityScope ? $wanted->value : $wanted;

                $wantedNames = match (true) {
                    $wanted instanceof VisibilityScope => [$definition->nameFor($wanted)],
                    $wanted === true => [$definition->name],
                    default => [],
                };

                $grant = [...$grant, ...$wantedNames];
                $revoke = [...$revoke, ...array_diff(array_intersect($definition->names(), $held), $wantedNames)];
            }

            if ($before === []) {
                return;
            }

            if ($actorGrants !== null) {
                $this->accessRules->ensureCanGrant($actorGrants, array_values(array_unique([...$grant, ...$revoke])));
            }

            if ($revoke !== []) {
                $role->revokePermissionTo($revoke);
            }

            if ($grant !== []) {
                $role->givePermissionTo($grant);
            }

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.role.permissions_changed',
                subject: $role,
                subjectLabel: $role->label,
                before: $before,
                after: $after,
                actorId: $actor?->id,
            ));

            $this->refreshAuthorization->handle();
        });
    }

    /**
     * The declaration of every row, checking each value fits its kind.
     *
     * @param  array<string, bool|VisibilityScope|null>  $grants
     * @return array<string, PermissionDefinition>
     *
     * @throws ValidationException
     */
    private function definitionsFor(array $grants): array
    {
        $definitions = [];

        foreach ($grants as $name => $value) {
            $definition = $this->registry->get($name);

            if ($definition === null) {
                throw ValidationException::withMessages([
                    'permissions' => __('The permission :name does not exist.', ['name' => $name]),
                ]);
            }

            $fits = $definition->scoped
                ? $value === null || $value instanceof VisibilityScope
                : is_bool($value);

            if (! $fits) {
                throw ValidationException::withMessages([
                    'permissions' => $definition->scoped
                        ? __('The permission :name needs a scope (own, team or all) or none.', ['name' => $name])
                        : __('The permission :name can only be granted or not.', ['name' => $name]),
                ]);
            }

            $definitions[$name] = $definition;
        }

        return $definitions;
    }

    /**
     * What the role holds of a declaration now: a bool for an unscoped
     * permission, the widest held scope (or null) for a scoped one.
     *
     * @param  array<int, string>  $held  The permission names the role holds
     */
    private function currentValue(PermissionDefinition $definition, array $held): bool|VisibilityScope|null
    {
        if (! $definition->scoped) {
            return in_array($definition->name, $held, true);
        }

        return VisibilityScope::widest(array_filter(
            VisibilityScope::cases(),
            fn (VisibilityScope $scope): bool => in_array($definition->nameFor($scope), $held, true),
        ));
    }
}
