<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\Concerns\RoleValidationRules;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\RoleData;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Policies\AccessRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Changes a role's label or description (DES-0003 "Roles" and the amendment
 * 2026-12-14 "Delegation limits"). Audited as `platform.role.updated` with
 * the changed fields only; a save that changes nothing records nothing.
 *
 * Rules enforced here, so they bind every caller: every role keeps its key
 * and no two roles share a label in any letter case (D5); the actor needs
 * `platform.role.update`, read fresh, and an active account (D1, D8); a
 * non-Owner does not change a role they hold (D4), a privileged role (D2),
 * or a role beyond their own grants (D3). Everything is decided inside the
 * authorization lock.
 */
class UpdateRole
{
    use RoleValidationRules;

    public function __construct(
        private RecordAudit $recordAudit,
        private RefreshAuthorization $refreshAuthorization,
        private AccessRules $accessRules,
    ) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work such as a pack relabelling roles
     *
     * @throws AuthorizationException when the delegation limits refuse the change
     * @throws ValidationException when the key changes, the label is taken, or a field is invalid
     */
    public function handle(?User $actor, Role $role, RoleData $data): Role
    {
        if ($data->name !== $role->name) {
            throw ValidationException::withMessages([
                'name' => __('The key of a role cannot be changed.'),
            ]);
        }

        return DB::transaction(function () use ($actor, $role, $data): Role {
            $this->accessRules->lock();
            $held = $this->accessRules->actor($actor, 'platform.role.update', self::class);
            $role->refresh();

            if ($held !== null) {
                $this->accessRules->ensureCanManageRole($held, $role);
            }

            Validator::make($data->toArray(), $this->roleRules($role->id))->validate();

            $role->fill($data->toArray());
            $changed = array_keys($role->getDirty());

            if ($changed === []) {
                return $role;
            }

            $before = array_intersect_key($role->getOriginal(), array_flip($changed));
            $role->save();

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.role.updated',
                subject: $role,
                subjectLabel: $role->label,
                before: $before,
                after: array_intersect_key($data->toArray(), array_flip($changed)),
                actorId: $actor?->id,
            ));

            $this->refreshAuthorization->handle();

            return $role;
        });
    }
}
