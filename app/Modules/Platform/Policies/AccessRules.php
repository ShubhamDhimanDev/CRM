<?php

namespace App\Modules\Platform\Policies;

use App\Models\User;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Data\HeldGrants;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\VisibilityScope;
use App\Modules\Platform\Models\Role;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use LogicException;
use Spatie\Permission\PermissionRegistrar;

/**
 * The delegation limits every access Action applies (DES-0003 amendment
 * 2026-12-14, D1-D5, D7, D8). Access Actions: `CreateRole`, `UpdateRole`,
 * `DeleteRole`, `UpdateRolePermissions`, `UpdateUserRoles` and TASK-0020's
 * user Actions.
 *
 * Each access Action opens its transaction with `lock()`, then calls
 * `actor()`, then the `ensure*()` checks for the change it computed. Every
 * read here goes to the database, never to spatie's cached permission map or
 * to loaded relations, so a decision is taken on current data.
 *
 * A null actor is trusted system work (install, upgrade, packs, an accepted
 * invitation): D1-D4 are skipped for it. Refusals are logged at `warning`,
 * because the audit row of a refused change rolls back with the transaction.
 *
 * The Platform gate (`PermissionGate`) keeps answering per-request checks;
 * these rules are only for changes to access.
 */
final class AccessRules
{
    public function __construct(
        private PermissionRegistry $registry,
        private PermissionRegistrar $permissionRegistrar,
    ) {}

    /**
     * Takes the authorization lock (D8): the `owner` role row, locked for
     * update, as the first statement of the access Action's transaction, so
     * access changes happen one at a time. Re-entrant: a nested Action locks
     * the row its transaction already holds.
     *
     * @throws LogicException when called outside a transaction
     */
    public function lock(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('The authorization lock is taken inside the access Action\'s transaction.');
        }

        DB::table($this->table('roles'))
            ->where('name', DefaultRole::Owner->value)
            ->where('guard_name', $this->guard())
            ->lockForUpdate()
            ->value('id');
    }

    /**
     * Reads the actor afresh and checks they may run the Action: the D7
     * tripwire, D1 (deactivated accounts change nothing) and a fresh check
     * of the Action's own permission (D8). Returns null for system work.
     *
     * @param  string  $permission  The permission the Action needs, for example `platform.role.update`
     * @param  string  $action  The Action's class, for the refusal log
     *
     * @throws AuthorizationException
     * @throws LogicException when a null actor is passed while a user is signed in
     */
    public function actor(?User $actor, string $permission, string $action): ?HeldGrants
    {
        if ($actor === null) {
            if (Auth::check()) {
                throw new LogicException('Pass the signed-in user as the actor.');
            }

            return null;
        }

        $fresh = User::query()->select(['id', 'deactivated_at'])->find($actor->id);

        if ($fresh === null || $fresh->deactivated_at !== null) {
            throw $this->refuse($actor->id, $action, 'D1', new AuthorizationException(__('Your account is deactivated.')));
        }

        $held = $this->heldGrants($actor->id, $action);

        if (! $held->covers($permission)) {
            throw $this->refuse($actor->id, $action, 'D8', new AuthorizationException(__('You do not have permission to do this.')));
        }

        return $held;
    }

    /**
     * D2 and D3 on roles being assigned or removed: a non-Owner may not
     * assign a privileged role, and may only assign roles within their own
     * grants.
     *
     * @param  iterable<Role>  $roles
     *
     * @throws AuthorizationException when a role is privileged (D2)
     * @throws ValidationException when a role is beyond the actor's grants (D3)
     */
    public function ensureCanAssign(HeldGrants $actor, iterable $roles): void
    {
        if ($actor->isOwner) {
            return;
        }

        $ids = [];

        foreach ($roles as $role) {
            $ids[] = $role->id;
        }

        $grants = $this->rolesWithGrants($ids);

        foreach ($grants as $role) {
            if ($role['privileged']) {
                throw $this->refuse($actor->actorId, $actor->action, 'D2', new AuthorizationException(
                    __('Only an Owner may assign or remove the :role role.', ['role' => $role['label']]),
                ));
            }
        }

        $notAllowed = array_values(array_map(
            fn (array $role): string => $role['label'],
            array_filter($grants, fn (array $role): bool => ! $this->within($actor, $role['permissions'])),
        ));

        if ($notAllowed !== []) {
            throw $this->refuse($actor->actorId, $actor->action, 'D3', ValidationException::withMessages([
                'roles' => __('You can only assign roles whose permissions you hold yourself. Not allowed: :roles.', ['roles' => implode(', ', $notAllowed)]),
            ]));
        }
    }

    /**
     * D4 (nobody changes their own access), then for a non-Owner D2 (no
     * user holding a privileged role) and D3 (only users whose roles are
     * within the actor's grants), on the target's current roles.
     *
     * @param  string  $ownAccessMessage  The D4 sentence for the Action, for example "You cannot deactivate your own account."
     *
     * @throws AuthorizationException
     */
    public function ensureCanManageUser(HeldGrants $actor, User $target, string $ownAccessMessage = 'You cannot change your own roles.'): void
    {
        if ($actor->actorId === $target->id) {
            throw $this->refuse($actor->actorId, $actor->action, 'D4', new AuthorizationException(__($ownAccessMessage)));
        }

        if ($actor->isOwner) {
            return;
        }

        $roles = $this->rolesOfUser($target->id);

        foreach ($roles as $role) {
            if ($role['privileged']) {
                throw $this->refuse($actor->actorId, $actor->action, 'D2', new AuthorizationException(
                    __('Only an Owner may manage :user, who holds the :role role.', ['user' => $target->name, 'role' => $role['label']]),
                ));
            }
        }

        foreach ($roles as $role) {
            if (! $this->within($actor, $role['permissions'])) {
                throw $this->refuse($actor->actorId, $actor->action, 'D3', new AuthorizationException(
                    __('You can only manage users whose roles are within your own permissions.'),
                ));
            }
        }
    }

    /**
     * For a non-Owner: D4 (not a role they hold), D2 (not a privileged role)
     * and D3 (only a role whose current grants are within theirs).
     *
     * @throws AuthorizationException
     */
    public function ensureCanManageRole(HeldGrants $actor, Role $role): void
    {
        if ($actor->isOwner) {
            return;
        }

        if ($actor->holdsRole($role->id)) {
            throw $this->refuse($actor->actorId, $actor->action, 'D4', new AuthorizationException(__('You cannot change a role you hold.')));
        }

        $grants = $this->rolesWithGrants([$role->id])[$role->id] ?? null;

        if ($grants === null) {
            return;
        }

        if ($grants['privileged']) {
            throw $this->refuse($actor->actorId, $actor->action, 'D2', new AuthorizationException(
                __('Only an Owner may change the :role role.', ['role' => $grants['label']]),
            ));
        }

        if (! $this->within($actor, $grants['permissions'])) {
            throw $this->refuse($actor->actorId, $actor->action, 'D3', new AuthorizationException(
                __('You can only change roles whose permissions you hold yourself.'),
            ));
        }
    }

    /**
     * D2 on access-management permissions and D3 on the rest, for the stored
     * permission names being granted or removed.
     *
     * @param  list<string>  $permissionNames
     *
     * @throws AuthorizationException when a name is an access-management permission (D2)
     * @throws ValidationException when a name is beyond the actor's grants (D3)
     */
    public function ensureCanGrant(HeldGrants $actor, array $permissionNames): void
    {
        if ($actor->isOwner) {
            return;
        }

        $accessManagement = $this->registry->accessManagementNames();

        foreach ($permissionNames as $name) {
            if (in_array($name, $accessManagement, true)) {
                throw $this->refuse($actor->actorId, $actor->action, 'D2', new AuthorizationException(
                    __('Only an Owner may grant or remove ":permission".', ['permission' => $this->permissionLabel($name)]),
                ));
            }
        }

        $notAllowed = array_values(array_unique(array_map(
            $this->permissionLabel(...),
            array_filter($permissionNames, fn (string $name): bool => ! $actor->covers($name)),
        )));

        if ($notAllowed !== []) {
            throw $this->refuse($actor->actorId, $actor->action, 'D3', ValidationException::withMessages([
                'permissions' => __('You can only grant permissions you hold yourself, at the same or a narrower scope. Not allowed: :permissions.', ['permissions' => implode(', ', $notAllowed)]),
            ]));
        }
    }

    /**
     * The actor's roles and grants, in one query.
     */
    private function heldGrants(int $userId, string $action): HeldGrants
    {
        $roles = $this->rolesOfUser($userId);
        $permissionNames = array_values(array_unique(array_merge([], ...array_column($roles, 'permissions'))));
        $scopes = [];

        foreach ($permissionNames as $name) {
            $definition = $this->registry->definitionOf($name);

            if ($definition === null || ! $definition->scoped) {
                continue;
            }

            $scope = VisibilityScope::from(substr($name, strlen($definition->name) + 1));
            $scopes[$definition->name] = VisibilityScope::widest(array_filter([$scopes[$definition->name] ?? null, $scope]));
        }

        return new HeldGrants(
            actorId: $userId,
            isOwner: in_array(DefaultRole::Owner->value, array_column($roles, 'name'), true),
            roleIds: array_keys($roles),
            permissionNames: $permissionNames,
            widestScopes: array_filter($scopes),
            action: $action,
        );
    }

    /**
     * The roles a user holds, with their grants.
     *
     * @return array<int, array{name: string, label: string, privileged: bool, permissions: list<string>}>
     */
    private function rolesOfUser(int $userId): array
    {
        $modelHasRoles = $this->table('model_has_roles');

        return $this->mapRoles($this->rolesQuery()
            ->join($modelHasRoles, $modelHasRoles.'.'.$this->permissionRegistrar->pivotRole, '=', 'roles.id')
            ->where($modelHasRoles.'.model_type', (new User)->getMorphClass())
            ->where($modelHasRoles.'.'.config('permission.column_names.model_morph_key'), $userId));
    }

    /**
     * The given roles with their grants.
     *
     * @param  list<int>  $roleIds
     * @return array<int, array{name: string, label: string, privileged: bool, permissions: list<string>}>
     */
    private function rolesWithGrants(array $roleIds): array
    {
        if ($roleIds === []) {
            return [];
        }

        return $this->mapRoles($this->rolesQuery()->whereIn('roles.id', $roleIds));
    }

    /**
     * Roles joined to the names of the permissions they grant (none: a null name).
     */
    private function rolesQuery(): Builder
    {
        $roleHasPermissions = $this->table('role_has_permissions');
        $permissions = $this->table('permissions');

        return DB::table($this->table('roles').' as roles')
            ->leftJoin($roleHasPermissions, $roleHasPermissions.'.'.$this->permissionRegistrar->pivotRole, '=', 'roles.id')
            ->leftJoin($permissions, $permissions.'.id', '=', $roleHasPermissions.'.'.$this->permissionRegistrar->pivotPermission)
            ->where('roles.guard_name', $this->guard())
            ->orderBy('roles.id')
            ->select(['roles.id', 'roles.name', 'roles.label', 'roles.is_system', $permissions.'.name as permission']);
    }

    /**
     * Groups the rows of `rolesQuery()` by role. A role is privileged when it
     * is a system role (`owner`, `admin`) or grants an access-management
     * permission.
     *
     * @return array<int, array{name: string, label: string, privileged: bool, permissions: list<string>}>
     */
    private function mapRoles(Builder $query): array
    {
        $accessManagement = $this->registry->accessManagementNames();
        $roles = [];

        foreach ($query->get() as $row) {
            $id = (int) $row->id;
            $name = (string) $row->name;

            $roles[$id] ??= [
                'name' => $name,
                'label' => (string) $row->label !== '' ? (string) $row->label : $name,
                'privileged' => (bool) $row->is_system || in_array($name, [DefaultRole::Owner->value, DefaultRole::Admin->value], true),
                'permissions' => [],
            ];

            if ($row->permission === null) {
                continue;
            }

            $permission = (string) $row->permission;
            $roles[$id]['permissions'][] = $permission;
            $roles[$id]['privileged'] = $roles[$id]['privileged'] || in_array($permission, $accessManagement, true);
        }

        return $roles;
    }

    /**
     * Whether every permission name is within the actor's grants.
     *
     * @param  list<string>  $permissionNames
     */
    private function within(HeldGrants $actor, array $permissionNames): bool
    {
        foreach ($permissionNames as $name) {
            if (! $actor->covers($name)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The registry label of a stored permission name, with the scope of a
     * scoped one ("View deals (all)"); the name itself when undeclared.
     */
    private function permissionLabel(string $name): string
    {
        $definition = $this->registry->definitionOf($name);

        if ($definition === null) {
            return $name;
        }

        if (! $definition->scoped) {
            return $definition->label;
        }

        return $definition->label.' ('.substr($name, strlen($definition->name) + 1).')';
    }

    /**
     * Logs a refusal and returns the exception to throw.
     *
     * @template TException of AuthorizationException|ValidationException
     *
     * @param  TException  $exception
     * @return TException
     */
    private function refuse(int $actorId, string $action, string $rule, AuthorizationException|ValidationException $exception): AuthorizationException|ValidationException
    {
        Log::warning('Access change refused.', [
            'actor_id' => $actorId,
            'action' => $action,
            'rule' => $rule,
            'reason' => $exception->getMessage(),
        ]);

        return $exception;
    }

    private function table(string $key): string
    {
        return (string) config("permission.table_names.{$key}");
    }

    private function guard(): string
    {
        return (string) config('auth.defaults.guard');
    }
}
