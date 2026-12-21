<?php

namespace App\Modules\Platform\Http\Requests\Admin;

use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Enums\VisibilityScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the changed rows of one role's column of the permission matrix:
 * a list of `{name, value}`, because permission names contain dots. The
 * value is a bool, or for a scoped permission a scope or null (none). Only
 * permissions of enabled modules are accepted, as the matrix shows no others.
 */
class UpdateRolePermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(PermissionRegistry $permissions, ModuleRegistry $modules): array
    {
        $names = array_keys(array_filter(
            $permissions->all(),
            fn (PermissionDefinition $definition): bool => $modules->isEnabled($definition->module()),
        ));

        return [
            'permissions' => ['present', 'list'],
            'permissions.*' => ['required', 'array:name,value'],
            'permissions.*.name' => ['required', 'string', 'distinct', Rule::in($names)],
            'permissions.*.value' => ['present', 'nullable', Rule::in([true, false, ...array_column(VisibilityScope::cases(), 'value')])],
        ];
    }

    /**
     * The rows as `UpdateRolePermissions` takes them, which checks that each
     * value fits its permission.
     *
     * @return array<string, bool|VisibilityScope|null>
     */
    public function grants(): array
    {
        /** @var list<array{name: string, value: bool|string|null}> $rows */
        $rows = $this->validated('permissions');
        $grants = [];

        foreach ($rows as $row) {
            $grants[$row['name']] = is_string($row['value']) ? VisibilityScope::tryFrom($row['value']) : $row['value'];
        }

        return $grants;
    }
}
