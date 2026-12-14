<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Role;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

/**
 * Sets the roles a user holds (ADR-0009 sections 1 and 6, DES-0003 "Roles").
 * Users get permissions through roles only, never directly. Audited as
 * `platform.user.roles_changed` with the role keys before and after; a save
 * that changes nothing records nothing.
 *
 * Rules enforced here, so they bind the Owner too: nobody changes their own
 * roles; only an Owner grants or revokes the Owner role; the last active
 * Owner keeps it. The Owner assignments are locked while the last-Owner
 * guard counts them, so two concurrent removals cannot both pass. The caller
 * authorises `platform.user.update`.
 */
class UpdateUserRoles
{
    public function __construct(
        private RecordAudit $recordAudit,
        private RefreshAuthorization $refreshAuthorization,
        private PermissionRegistrar $permissionRegistrar,
    ) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work such as `crm:install` or an accepted invitation
     * @param  list<string>  $roleNames  Role keys the user holds afterwards
     *
     * @throws AuthorizationException when the actor changes their own roles, or a non-Owner grants or revokes the Owner role
     * @throws ValidationException when a role does not exist, or the change would leave no active Owner
     */
    public function handle(?User $actor, User $user, array $roleNames): void
    {
        if ($actor !== null && $actor->is($user)) {
            throw new AuthorizationException(__('You cannot change your own roles.'));
        }

        $roles = $this->rolesNamed($roleNames);

        DB::transaction(function () use ($actor, $user, $roles): void {
            $before = $user->roles()->orderBy('name')->pluck('name')->all();
            $after = $roles->pluck('name')->sort()->values()->all();

            if ($before === $after) {
                return;
            }

            $owner = DefaultRole::Owner->value;
            $changesOwner = in_array($owner, $before, true) !== in_array($owner, $after, true);

            if ($changesOwner && $actor !== null && ! DefaultRole::isActiveOwner($actor)) {
                throw new AuthorizationException(__('Only an Owner may grant or revoke the Owner role.'));
            }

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
