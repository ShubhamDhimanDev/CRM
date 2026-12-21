<?php

namespace App\Modules\Platform\Policies;

use App\Models\User;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Data\HeldGrants;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\VisibilityScope;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Models\Team;
use App\Modules\Platform\Queries\TeamTree;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseTransactionRecord;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use LogicException;
use Spatie\Permission\PermissionRegistrar;
use WeakMap;

/**
 * The delegation limits every access Action applies (DES-0003 amendments
 * 2026-12-14, D1-D5, D7, D8, and 2026-12-21, D9). Access Actions: `CreateRole`, `UpdateRole`,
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
     * The application transactions that hold the authorization lock, with
     * whether that is the outermost application transaction. Weak keys: an
     * entry goes away with its transaction.
     *
     * @var WeakMap<DatabaseTransactionRecord, bool>|null
     */
    private static ?WeakMap $locks = null;

    /**
     * Takes the authorization lock (D8): the `owner` role row, locked for
     * update, so access changes happen one at a time. Re-entrant: a nested
     * Action inside a transaction that already holds the lock reuses it.
     *
     * Call it as the first statement of the outermost transaction: on MySQL
     * a REPEATABLE READ snapshot taken by an earlier read would otherwise
     * predate the lock, and later reads would be stale (REV-0006 R1).
     * `actor()` refuses a user actor unless the outermost transaction took
     * the lock. It does not detect a statement that ran before the lock in
     * that transaction; keeping that order is the caller's job.
     *
     * @throws LogicException when called outside a transaction
     */
    public function lock(): void
    {
        $transactions = $this->applicationTransactions();

        if ($transactions === []) {
            throw new LogicException('The authorization lock is taken inside the access Action\'s transaction.');
        }

        self::$locks ??= new WeakMap;

        foreach ($transactions as $transaction) {
            if (isset(self::$locks[$transaction])) {
                return;
            }
        }

        DB::table($this->table('roles'))
            ->where('name', DefaultRole::Owner->value)
            ->where('guard_name', $this->guard())
            ->lockForUpdate()
            ->value('id');

        self::$locks[$transactions[count($transactions) - 1]] = count($transactions) === 1;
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

        $this->ensureOutermostTransactionHoldsLock();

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
     * D9: a non-Owner invites people only into teams whose records they see
     * themselves: their own teams and the sub-teams of those.
     *
     * @param  list<int>  $teamIds  Existing teams the invited person joins
     *
     * @throws ValidationException when a team is outside the actor's teams
     */
    public function ensureCanInviteIntoTeams(HeldGrants $actor, array $teamIds): void
    {
        $outside = $this->namesOfTeamsOutside($actor, $teamIds);

        if ($outside !== null) {
            throw $this->refuse($actor->actorId, $actor->action, 'D9', ValidationException::withMessages([
                'teams' => __('You can only invite people into your own teams. Not allowed: :teams.', ['teams' => $outside]),
            ]));
        }
    }

    /**
     * D9 for an existing user: a non-Owner adds people only to their own
     * teams and the sub-teams of those. Taking someone out of a team is not
     * limited, because it opens no records.
     *
     * @param  list<int>  $teamIds  Existing teams the user joins with this change
     *
     * @throws ValidationException when a team is outside the actor's teams
     */
    public function ensureCanAddToTeams(HeldGrants $actor, array $teamIds): void
    {
        $outside = $this->namesOfTeamsOutside($actor, $teamIds);

        if ($outside !== null) {
            throw $this->refuse($actor->actorId, $actor->action, 'D9', ValidationException::withMessages([
                'teams' => __('You can only add people to your own teams. Not allowed: :teams.', ['teams' => $outside]),
            ]));
        }
    }

    /**
     * D9 for the tree: a non-Owner moves only their own teams and the
     * sub-teams of those, so nobody makes a team their own by moving it. The
     * new parent is not limited: the move opens only records the actor
     * already sees.
     *
     * @throws ValidationException when the team is outside the actor's teams
     */
    public function ensureCanMoveTeam(HeldGrants $actor, Team $team): void
    {
        if ($this->namesOfTeamsOutside($actor, [$team->id]) !== null) {
            throw $this->refuse($actor->actorId, $actor->action, 'D9', ValidationException::withMessages([
                'team' => __('You can only move your own teams and the teams under them.'),
            ]));
        }
    }

    /**
     * The names of the teams that are not the actor's own or a sub-team of
     * those, read fresh; null when there are none, as for an Owner.
     *
     * @param  list<int>  $teamIds
     */
    private function namesOfTeamsOutside(HeldGrants $actor, array $teamIds): ?string
    {
        if ($actor->isOwner || $teamIds === []) {
            return null;
        }

        $outside = array_values(array_diff($teamIds, TeamTree::freshVisibleTeamIds($actor->actorId)));

        return $outside === []
            ? null
            : Team::query()->whereKey($outside)->orderBy('name')->pluck('name')->implode(', ');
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

        $refusal = $this->refusalToManage($actor, $target->name, $this->rolesOfUser($target->id));

        if ($refusal !== null) {
            throw $this->refuse($actor->actorId, $actor->action, $refusal['rule'], new AuthorizationException($refusal['message']));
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

        $refusal = $this->refusalToManageRole($actor, $role->id, $this->rolesWithGrants([$role->id])[$role->id] ?? null);

        if ($refusal !== null) {
            throw $this->refuse($actor->actorId, $actor->action, $refusal['rule'], new AuthorizationException($refusal['message']));
        }
    }

    /**
     * Why the actor may not change each role (D2, D3, D4); null when they
     * may. Advisory, like the other `*For()` helpers.
     *
     * @return array<int, string|null> Keyed by role id
     */
    public function refusalsToManageRolesFor(HeldGrants $actor): array
    {
        $refusals = [];

        foreach ($this->mapRoles($this->rolesQuery()) as $id => $role) {
            $refusals[$id] = $actor->isOwner ? null : ($this->refusalToManageRole($actor, $id, $role)['message'] ?? null);
        }

        return $refusals;
    }

    /**
     * D4, D2 and D3, in that order, for a non-Owner changing a role.
     *
     * @param  array{name: string, label: string, privileged: bool, permissions: list<string>}|null  $role
     * @return array{rule: string, message: string}|null
     */
    private function refusalToManageRole(HeldGrants $actor, int $roleId, ?array $role): ?array
    {
        return match (true) {
            $actor->holdsRole($roleId) => ['rule' => 'D4', 'message' => (string) __('You cannot change a role you hold.')],
            $role === null => null,
            $role['privileged'] => ['rule' => 'D2', 'message' => (string) __('Only an Owner may change the :role role.', ['role' => $role['label']])],
            ! $this->within($actor, $role['permissions']) => ['rule' => 'D3', 'message' => (string) __('You can only change roles whose permissions you hold yourself.')],
            default => null,
        };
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
     * The last-Owner guard (DES-0003 "Roles"): whether an active Owner other
     * than the user remains. Locks the Owner role assignments and the
     * Owners' rows after the authorization lock, so two concurrent requests
     * cannot both pass. Call it inside the access Action's transaction.
     */
    public function hasAnotherActiveOwner(User $user): bool
    {
        $ownerRoleId = DB::table($this->table('roles'))
            ->where('name', DefaultRole::Owner->value)
            ->where('guard_name', $this->guard())
            ->value('id');

        if ($ownerRoleId === null) {
            return false;
        }

        $ownerIds = DB::table($this->table('model_has_roles'))
            ->where($this->permissionRegistrar->pivotRole, $ownerRoleId)
            ->where('model_type', $user->getMorphClass())
            ->lockForUpdate()
            ->pluck((string) config('permission.column_names.model_morph_key'));

        return User::query()
            ->whereIn('id', $ownerIds)
            ->whereKeyNot($user->id)
            ->whereNull('deactivated_at')
            ->lockForUpdate()
            ->value('id') !== null;
    }

    /**
     * Whether the user holds the Owner role, read from the database.
     */
    public function holdsOwnerRole(User $user): bool
    {
        return array_any(
            $this->rolesOfUser($user->id),
            fn (array $role): bool => $role['name'] === DefaultRole::Owner->value,
        );
    }

    /**
     * The actor's current grants, for the `*For()` helpers the admin pages
     * use to offer only what the Actions allow. Advisory: no lock is taken,
     * and every Action checks again.
     */
    public function advisoryGrants(User $actor): HeldGrants
    {
        return $this->heldGrants($actor->id, 'advisory');
    }

    /**
     * Every role with whether the actor may assign it (D2, D3), by label.
     *
     * @return list<array{name: string, label: string, privileged: bool, assignable: bool}>
     */
    public function rolesFor(HeldGrants $actor): array
    {
        $roles = array_map(fn (array $role): array => [
            'name' => $role['name'],
            'label' => $role['label'],
            'privileged' => $role['privileged'],
            'assignable' => $actor->isOwner || (! $role['privileged'] && $this->within($actor, $role['permissions'])),
        ], array_values($this->mapRoles($this->rolesQuery())));

        usort($roles, fn (array $a, array $b): int => strcasecmp($a['label'], $b['label']));

        return $roles;
    }

    /**
     * Why the actor may not manage each of the given other users (D2, D3);
     * null when they may. The actor's own account (D4) is not judged here.
     *
     * @param  iterable<User>  $users
     * @return array<int, string|null> Keyed by user id
     */
    public function refusalsToManageFor(HeldGrants $actor, iterable $users): array
    {
        $names = [];

        foreach ($users as $user) {
            $names[$user->id] = $user->name;
        }

        if ($actor->isOwner || $names === []) {
            return array_map(fn (): ?string => null, $names);
        }

        $morphKey = (string) config('permission.column_names.model_morph_key');
        $assignments = DB::table($this->table('model_has_roles'))
            ->where('model_type', (new User)->getMorphClass())
            ->whereIn($morphKey, array_keys($names))
            ->get([$this->permissionRegistrar->pivotRole.' as role_id', $morphKey.' as user_id']);

        $roles = $this->rolesWithGrants(array_values(array_unique($assignments->map(fn (object $row): int => (int) $row->role_id)->all())));
        $rolesOfUsers = [];

        foreach ($assignments as $row) {
            if (isset($roles[(int) $row->role_id])) {
                $rolesOfUsers[(int) $row->user_id][] = $roles[(int) $row->role_id];
            }
        }

        $refusals = [];

        foreach ($names as $id => $name) {
            $refusals[$id] = $this->refusalToManage($actor, $name, $rolesOfUsers[$id] ?? [])['message'] ?? null;
        }

        return $refusals;
    }

    /**
     * D2 (a privileged role) and D3 (a role beyond the actor's grants) for a
     * non-Owner managing a user with the given roles.
     *
     * @param  array<array-key, array{name: string, label: string, privileged: bool, permissions: list<string>}>  $roles
     * @return array{rule: string, message: string}|null
     */
    private function refusalToManage(HeldGrants $actor, string $userName, array $roles): ?array
    {
        foreach ($roles as $role) {
            if ($role['privileged']) {
                return [
                    'rule' => 'D2',
                    'message' => (string) __('Only an Owner may manage :user, who holds the :role role.', ['user' => $userName, 'role' => $role['label']]),
                ];
            }
        }

        foreach ($roles as $role) {
            if (! $this->within($actor, $role['permissions'])) {
                return [
                    'rule' => 'D3',
                    'message' => (string) __('You can only manage users whose roles are within your own permissions.'),
                ];
            }
        }

        return null;
    }

    /**
     * REV-0006 R1: a decision for a user actor needs the authorization lock
     * taken in the outermost application transaction. An access Action nested
     * in a transaction that did not take it could decide on a snapshot older
     * than the lock. Statements that ran before `lock()` in the outermost
     * transaction are not detected.
     *
     * @throws LogicException
     */
    private function ensureOutermostTransactionHoldsLock(): void
    {
        $outermost = $this->applicationTransactions()[0] ?? null;

        if ($outermost === null || self::$locks === null || (self::$locks[$outermost] ?? false) !== true) {
            throw new LogicException('An access Action run for a user must take the authorization lock in the outermost transaction (D8).');
        }
    }

    /**
     * The open transactions of the default connection that belong to the
     * application, outermost first. A test's wrapping transaction
     * (`RefreshDatabase`) is not one of them.
     *
     * @return list<DatabaseTransactionRecord>
     */
    private function applicationTransactions(): array
    {
        $connection = DB::connection()->getName();

        return array_values(array_filter(
            app('db.transactions')->callbackApplicableTransactions()->all(),
            fn (DatabaseTransactionRecord $transaction): bool => $transaction->connection === $connection,
        ));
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
