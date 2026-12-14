<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Policies\AccessRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

/**
 * Sets the roles a user holds (ADR-0009 sections 1 and 6, DES-0003 "Roles"
 * and the amendment 2026-12-14 "Delegation limits"). Users get permissions
 * through roles only, never directly. Audited as `platform.user.roles_changed`
 * with the role keys before and after; a save that changes nothing records
 * nothing.
 *
 * Rules enforced here, so they bind every caller: nobody changes their own
 * roles (Owners included); the actor needs `platform.user.update`, read
 * fresh, and an active account (D1, D8); only an Owner assigns or removes a
 * privileged role or manages a user who holds one (D2); a non-Owner assigns
 * only roles within their own grants, to users whose roles are within them
 * (D3); the last active Owner keeps the Owner role. Everything is decided
 * inside the authorization lock; the Owner assignments are locked after it
 * while the last-Owner guard counts them.
 */
class UpdateUserRoles
{
    public function __construct(
        private RecordAudit $recordAudit,
        private RefreshAuthorization $refreshAuthorization,
        private PermissionRegistrar $permissionRegistrar,
        private AccessRules $accessRules,
    ) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work such as `crm:install` or an accepted invitation
     * @param  list<string>  $roleNames  Role keys the user holds afterwards
     *
     * @throws AuthorizationException when the actor changes their own roles, or the delegation limits refuse the change
     * @throws ValidationException when a role does not exist or is beyond the actor's grants, or the change would leave no active Owner
     */
    public function handle(?User $actor, User $user, array $roleNames): void
    {
        if ($actor !== null && $actor->is($user)) {
            throw new AuthorizationException(__('You cannot change your own roles.'));
        }

        DB::transaction(function () use ($actor, $user, $roleNames): void {
            $this->accessRules->lock();
            $held = $this->accessRules->actor($actor, 'platform.user.update', self::class);

            $roles = $this->rolesNamed($roleNames);
            $user->refresh();

            if ($held !== null) {
                $this->accessRules->ensureCanManageUser($held, $user);
            }

            $before = $user->roles()->orderBy('name')->pluck('name')->all();
            $after = $roles->pluck('name')->sort()->values()->all();

            if ($before === $after) {
                return;
            }

            if ($held !== null) {
                $this->accessRules->ensureCanAssign($held, $roles->whereNotIn('name', $before));
            }

            $owner = DefaultRole::Owner->value;

            if (in_array($owner, $before, true) && ! in_array($owner, $after, true)) {
                $this->ensureAnotherActiveOwner($user);
            }

            $user->syncRoles($roles);

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.user.roles_changed',
                subject: $user,
                subjectLabel: "{$user->name} <{$user->email}>",
                before: ['roles' => $before],
                after: ['roles' => $after],
                actorId: $actor?->id,
            ));

            $this->refreshAuthorization->handle();
        });
    }

    /**
     * @param  list<string>  $roleNames
     * @return Collection<int, Role>
     *
     * @throws ValidationException
     */
    private function rolesNamed(array $roleNames): Collection
    {
        $roleNames = array_values(array_unique($roleNames));

        $roles = Role::query()
            ->where('guard_name', config('auth.defaults.guard'))
            ->whereIn('name', $roleNames)
            ->get();

        $unknown = array_diff($roleNames, $roles->pluck('name')->all());

        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'roles' => __('These roles do not exist: :roles.', ['roles' => implode(', ', $unknown)]),
            ]);
        }

        return $roles;
    }

    /**
     * Refuses to take the Owner role from the last active Owner (DES-0003 "Roles").
     *
     * @throws ValidationException
     */
    private function ensureAnotherActiveOwner(User $user): void
    {
        if ($user->deactivated_at !== null) {
            return;
        }

        $ownerRole = Role::query()
            ->where('name', DefaultRole::Owner->value)
            ->where('guard_name', config('auth.defaults.guard'))
            ->sole();

        $ownerIds = DB::table(config('permission.table_names.model_has_roles'))
            ->where($this->permissionRegistrar->pivotRole, $ownerRole->id)
            ->where('model_type', $user->getMorphClass())
            ->lockForUpdate()
            ->pluck(config('permission.column_names.model_morph_key'));

        $otherActiveOwners = User::query()
            ->whereIn('id', $ownerIds)
            ->whereKeyNot($user->id)
            ->whereNull('deactivated_at')
            ->exists();

        if (! $otherActiveOwners) {
            throw ValidationException::withMessages([
                'roles' => __('The last active Owner cannot lose the Owner role.'),
            ]);
        }
    }
}
