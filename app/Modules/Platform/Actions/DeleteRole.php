<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Models\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a non-system role that no user holds (DES-0003 "Roles"), with its
 * grants. Audited as `platform.role.deleted` with the role's fields and
 * permission names as they were.
 *
 * The role row is locked first, so a role assigned at the same moment is
 * either seen as held (and kept) or assigned after the delete fails. The
 * caller authorises `platform.role.update`.
 */
class DeleteRole
{
    public function __construct(
        private RecordAudit $recordAudit,
        private RefreshAuthorization $refreshAuthorization,
    ) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work
     *
     * @throws ValidationException when the role is a system role or is still held by a user
     */
    public function handle(?User $actor, Role $role): void
    {
        if ($role->is_system) {
            throw ValidationException::withMessages([
                'role' => __('A system role cannot be deleted.'),
            ]);
        }

        DB::transaction(function () use ($actor, $role): void {
            $locked = Role::query()->whereKey($role->id)->lockForUpdate()->firstOrFail();

            if ($locked->users()->exists()) {
                throw ValidationException::withMessages([
                    'role' => __('Remove this role from every user before deleting it.'),
                ]);
            }

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.role.deleted',
                subject: $locked,
                subjectLabel: $locked->label,
                before: [
                    'name' => $locked->name,
                    'label' => $locked->label,
                    'description' => $locked->description,
                    'permissions' => $locked->permissions()->orderBy('name')->pluck('name')->all(),
                ],
                actorId: $actor?->id,
            ));

            $locked->delete();

            $this->refreshAuthorization->handle();
        });
    }
}
