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
 * Creates a non-system role without permissions (DES-0003 "Roles"); grants
 * are set afterwards with `UpdateRolePermissions`. Audited as
 * `platform.role.created`.
 *
 * The actor needs `platform.role.update`, read fresh inside the
 * authorization lock, and an active account (DES-0003 amendment 2026-12-14,
 * D1, D8). The key is fixed once created and no two roles share a label in
 * any letter case (D5). System roles come only from the role templates
 * (`SyncPermissions`).
 */
class CreateRole
{
    use RoleValidationRules;

    public function __construct(
        private RecordAudit $recordAudit,
        private AccessRules $accessRules,
    ) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work such as `crm:install`
     *
     * @throws AuthorizationException when the actor is deactivated or lacks `platform.role.update`
     * @throws ValidationException when the key is malformed or taken, the label is taken, or a field is too long
     */
    public function handle(?User $actor, RoleData $data): Role
    {
        return DB::transaction(function () use ($actor, $data): Role {
            $this->accessRules->lock();
            $this->accessRules->actor($actor, 'platform.role.update', self::class);

            Validator::make($data->toArray(), $this->roleRules())->validate();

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
