<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\Concerns\RoleValidationRules;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\RoleData;
use App\Modules\Platform\Models\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Creates a non-system role without permissions (DES-0003 "Roles"); grants
 * are set afterwards with `UpdateRolePermissions`. Audited as
 * `platform.role.created`.
 *
 * The caller authorises `platform.role.update`. System roles come only from
 * the role templates (`SyncPermissions`).
 */
class CreateRole
{
    use RoleValidationRules;

    public function __construct(private RecordAudit $recordAudit) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work such as `crm:install`
     *
     * @throws ValidationException when the key is malformed or taken, or a field is too long
     */
    public function handle(?User $actor, RoleData $data): Role
    {
        Validator::make($data->toArray(), $this->roleRules())->validate();

        return DB::transaction(function () use ($actor, $data): Role {
            $role = Role::query()->create([
                ...$data->toArray(),
                'guard_name' => config('auth.defaults.guard'),
                'is_system' => false,
            ]);

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.role.created',
                subject: $role,
                subjectLabel: $role->label,
                after: $data->toArray(),
                actorId: $actor?->id,
            ));

            return $role;
        });
    }
}
