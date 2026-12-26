<?php

namespace App\Modules\Platform\Queries;

use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Data\HeldGrants;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\VisibilityScope;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Policies\AccessRules;
use Illuminate\Support\Str;

/**
 * The roles and the permission matrix for the roles admin page (DES-0003
 * "Roles", TASK-0023): permissions as rows grouped by module and resource,
 * roles as columns. Permissions of disabled modules are left out; their
 * grants stay stored (A1).
 *
 * What the actor may change (D2-D4) only decides what the page offers; the
 * role Actions check again on fresh data.
 */
class RoleMatrix
{
    public function __construct(
        private readonly PermissionRegistry $permissions,
        private readonly ModuleRegistry $modules,
        private readonly AccessRules $accessRules,
    ) {}

    /**
     * The rows, in registration order.
     *
     * @param  HeldGrants|null  $actor  The actor's grants when they may update roles; null for a read-only matrix
     * @return list<array{module: string, label: string, resources: list<array{label: string, permissions: list<array{name: string, label: string, description: string, managesAccess: bool, scopes: list<string>|null, isChangeable: bool}>}>}>
     */
    public function modules(?HeldGrants $actor): array
    {
        $modules = [];

        foreach ($this->visibleDefinitions() as $definition) {
            $module = $definition->module();
            $modules[$module][$definition->group][] = $this->permissionProps($definition, $actor);
        }

        $groups = [];

        foreach ($modules as $module => $resources) {
            $groups[] = [
                'module' => $module,
                'label' => $this->modules->label($module),
                'resources' => array_map(
                    fn (string $label, array $permissions): array => ['label' => $label, 'permissions' => $permissions],
                    array_map(strval(...), array_keys($resources)),
                    array_values($resources),
                ),
            ];
        }

        return $groups;
    }

    /**
     * The columns: the Owner first, then the other system roles, then the
     * rest by label.
     *
     * @param  HeldGrants|null  $actor  The actor's grants when they may update roles; null for a read-only list
     * @return list<array<string, mixed>>
     */
    public function roles(?HeldGrants $actor): array
    {
        $refusals = $actor === null ? [] : $this->accessRules->refusalsToManageRolesFor($actor);
        $definitions = $this->visibleDefinitions();
        $accessManagement = $this->permissions->accessManagementNames();

        return array_values(Role::query()
            ->where('guard_name', config('auth.defaults.guard'))
            ->with('permissions:id,name')
            ->withCount('users')
            ->get()
            ->sortBy([
                fn (Role $a, Role $b): int => ($b->name === DefaultRole::Owner->value) <=> ($a->name === DefaultRole::Owner->value),
                fn (Role $a, Role $b): int => $b->is_system <=> $a->is_system,
                fn (Role $a, Role $b): int => strcasecmp($a->label, $b->label),
            ])
            ->map(function (Role $role) use ($actor, $refusals, $definitions, $accessManagement): array {
                $held = array_values($role->permissions->pluck('name')->map(fn (mixed $name): string => (string) $name)->all());
                $isOwner = $role->name === DefaultRole::Owner->value;
                $userCount = (int) $role->getAttribute('users_count');
                $refusal = $refusals[$role->id] ?? null;
                $canUpdate = $actor !== null && $refusal === null;

                return [
                    'id' => $role->id,
                    'name' => $role->name,
                    'label' => $role->label !== '' ? $role->label : $role->name,
                    'description' => $role->description,
                    'isSystem' => $role->is_system,
                    'privileged' => $role->is_system || array_intersect($held, $accessManagement) !== [],
                    'requiresTwoFactor' => $role->requires_two_factor,
                    'userCount' => $userCount,
                    'grants' => array_map(
                        fn (PermissionDefinition $definition): bool|string|null => $this->grantOf($definition, $held, $isOwner),
                        $definitions,
                    ),
                    'can' => [
                        'update' => $canUpdate,
                        'updatePermissions' => $canUpdate && ! $isOwner,
                        'delete' => $canUpdate && ! $role->is_system && $userCount === 0,
                        'setTwoFactor' => $actor !== null && $actor->isOwner,
                    ],
                    'blockedReason' => $refusal,
                ];
            })
            ->all());
    }

    /**
     * The key for a new role with this label: lower-case snake_case, with a
     * number when another role already uses it. A default role's key is never
     * reused, because modules grant their defaults to it by key.
     */
    public function freeKeyFor(string $label): string
    {
        $key = trim((string) preg_replace('/[^a-z0-9]+/', '_', Str::lower(Str::ascii($label))), '_');
        $key = rtrim(mb_substr(preg_match('/^[a-z]/', $key) === 1 ? $key : rtrim('role_'.$key, '_'), 0, 45), '_');
        $taken = Role::query()->pluck('name')->all();
        $free = $key;

        for ($number = 2; in_array($free, $taken, true) || DefaultRole::tryFrom($free) !== null; $number++) {
            $free = "{$key}_{$number}";
        }

        return $free;
    }

    /**
     * The declarations of enabled modules, keyed by name.
     *
     * @return array<string, PermissionDefinition>
     */
    private function visibleDefinitions(): array
    {
        return array_filter(
            $this->permissions->all(),
            fn (PermissionDefinition $definition): bool => $this->modules->isEnabled($definition->module()),
        );
    }

    /**
     * One row. A scoped permission lists the scopes the actor may grant; a
     * read-only matrix lists every scope.
     *
     * @return array{name: string, label: string, description: string, managesAccess: bool, scopes: list<string>|null, isChangeable: bool}
     */
    private function permissionProps(PermissionDefinition $definition, ?HeldGrants $actor): array
    {
        $scopes = array_values(array_filter(
            VisibilityScope::cases(),
            fn (VisibilityScope $scope): bool => $actor === null || $actor->covers($definition->nameFor($scope)),
        ));

        return [
            'name' => $definition->name,
            'label' => $definition->label,
            'description' => $definition->description,
            'managesAccess' => $definition->managesAccess,
            'scopes' => $definition->scoped
                ? array_map(fn (VisibilityScope $scope): string => $scope->value, $scopes)
                : null,
            'isChangeable' => $actor !== null
                && ($actor->isOwner || ! $definition->managesAccess)
                && ($definition->scoped ? $scopes !== [] : $actor->covers($definition->name)),
        ];
    }

    /**
     * What a role holds of a declaration: a bool, or for a scoped one the
     * widest scope or null. The Owner is allowed everything by the gate.
     *
     * @param  list<string>  $held
     */
    private function grantOf(PermissionDefinition $definition, array $held, bool $isOwner): bool|string|null
    {
        if (! $definition->scoped) {
            return $isOwner || in_array($definition->name, $held, true);
        }

        if ($isOwner) {
            return VisibilityScope::All->value;
        }

        return VisibilityScope::widest(array_filter(
            VisibilityScope::cases(),
            fn (VisibilityScope $scope): bool => in_array($definition->nameFor($scope), $held, true),
        ))?->value;
    }
}
