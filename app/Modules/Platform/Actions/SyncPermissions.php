<?php

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\PermissionSyncResult;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Permission;
use App\Modules\Platform\Models\Role;
use Illuminate\Support\Facades\DB;

/**
 * Stores the registered permissions and the default role templates (ADR-0009
 * sections 1 and 2, DES-0003 A2 and "Permission registry"). Run by
 * `php artisan crm:permissions:sync`, and later by `crm:install` and
 * `crm:upgrade`.
 *
 * Only ever adds: it creates missing role templates and missing permissions,
 * and grants a declaration's default roles when either the permission or the
 * role is created by this run. It never deletes a permission or a role and
 * never revokes or re-adds a grant an admin changed. Permissions no module
 * declares any more are reported as orphans and kept (they are removed only
 * in a major release, ADR-0008). Running it again changes nothing.
 */
class SyncPermissions
{
    public function __construct(
        private PermissionRegistry $registry,
        private RecordAudit $recordAudit,
        private RefreshAuthorization $refreshAuthorization,
    ) {}

    public function handle(): PermissionSyncResult
    {
        return DB::transaction(function (): PermissionSyncResult {
            $guard = (string) config('auth.defaults.guard');

            [$roles, $createdRoles] = $this->ensureRoleTemplates($guard);
            $createdPermissions = $this->ensurePermissions($guard);
            $grants = $this->grantDefaults($roles, $createdRoles, $createdPermissions);

            $result = new PermissionSyncResult(
                createdPermissions: $createdPermissions,
                createdRoles: $createdRoles,
                grants: $grants,
                orphans: $this->orphans($guard),
            );

            if ($result->changedAnything()) {
                $this->recordAudit->handle(new AuditEntry(
                    event: 'platform.permission.synced',
                    context: [
                        'created_permissions' => $result->createdPermissions,
                        'created_roles' => $result->createdRoles,
                        'grants' => $result->grants,
                    ],
                ));

                $this->refreshAuthorization->handle();
            }

            return $result;
        });
    }

    /**
     * Every role on the guard keyed by role key, and the template keys created now.
     *
     * @return array{array<string, Role>, list<string>}
     */
    private function ensureRoleTemplates(string $guard): array
    {
        $roles = Role::query()->where('guard_name', $guard)->get()->keyBy('name')->all();
        $created = [];

        foreach (DefaultRole::cases() as $template) {
            if (array_key_exists($template->value, $roles)) {
                continue;
            }

            $roles[$template->value] = Role::query()->create([
                'name' => $template->value,
                'guard_name' => $guard,
                'label' => $template->label(),
                'description' => $template->description(),
                'is_system' => $template->isSystem(),
                'requires_two_factor' => $template->requiresTwoFactor(),
            ]);
            $created[] = $template->value;
        }

        return [$roles, $created];
    }

    /**
     * Creates the registered permission names that are not stored yet.
     *
     * @return list<string> The names created now
     */
    private function ensurePermissions(string $guard): array
    {
        $stored = Permission::query()->where('guard_name', $guard)->pluck('name')->all();
        $missing = array_values(array_diff($this->registry->names(), $stored));

        foreach ($missing as $name) {
            Permission::query()->create(['name' => $name, 'guard_name' => $guard]);
        }

        return $missing;
    }

    /**
     * Grants each declaration's defaults where the permission or the role is new.
     *
     * @param  array<string, Role>  $roles
     * @param  list<string>  $createdRoles
     * @param  list<string>  $createdPermissions
     * @return array<string, list<string>> The names granted now, keyed by role key
     */
    private function grantDefaults(array $roles, array $createdRoles, array $createdPermissions): array
    {
        $grants = [];

        foreach ($this->registry->all() as $definition) {
            foreach ($definition->defaultGrants() as $roleKey => $permission) {
                $isNew = in_array($permission, $createdPermissions, true) || in_array($roleKey, $createdRoles, true);

                if ($isNew && array_key_exists($roleKey, $roles)) {
                    $grants[$roleKey][] = $permission;
                }
            }
        }

        foreach ($grants as $roleKey => $permissions) {
            $roles[$roleKey]->givePermissionTo($permissions);
        }

        return $grants;
    }

    /**
     * Stored permission names that no module declares.
     *
     * @return list<string>
     */
    private function orphans(string $guard): array
    {
        $stored = Permission::query()->where('guard_name', $guard)->orderBy('name')->pluck('name')->all();

        return array_values(array_diff($stored, $this->registry->names()));
    }
}
