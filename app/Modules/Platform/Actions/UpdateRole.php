<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\Concerns\RoleValidationRules;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\RoleData;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Role;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Changes a role's key, label or description (DES-0003 "Roles"). Audited as
 * `platform.role.updated` with the changed fields only; a save that changes
 * nothing records nothing.
 *
 * Rules enforced here, so they bind the Owner too: a system role keeps its
 * key, and only an Owner may edit a system role. The caller authorises
 * `platform.role.update`.
 */
class UpdateRole
{
    use RoleValidationRules;

    public function __construct(
        private RecordAudit $recordAudit,
        private RefreshAuthorization $refreshAuthorization,
    ) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work such as a pack relabelling roles
     *
     * @throws AuthorizationException when a non-Owner edits a system role
     * @throws ValidationException when a system role's key changes, or a field is invalid
     */
    public function handle(?User $actor, Role $role, RoleData $data): Role
    {
        if ($role->is_system && $actor !== null && ! DefaultRole::isActiveOwner($actor)) {
            throw new AuthorizationException(__('Only an Owner may edit a system role.'));
        }

        if ($role->is_system && $data->name !== $role->name) {
            throw ValidationException::withMessages([
                'name' => __('The key of a system role cannot be changed.'),
            ]);
        }

        Validator::make($data->toArray(), $this->roleRules($role->id))->validate();

        return DB::transaction(function () use ($actor, $role, $data): Role {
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
