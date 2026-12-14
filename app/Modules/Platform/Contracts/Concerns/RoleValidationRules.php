<?php

namespace App\Modules\Platform\Contracts\Concerns;

use App\Modules\Platform\Models\Role;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * Validation rules for a role's key, label and description (DES-0003 "Roles"),
 * used by the role Actions and by the roles admin Form Requests.
 */
trait RoleValidationRules
{
    /**
     * Get the validation rules used to validate a role.
     *
     * @return array<string, array<int, Unique|ValidationRule|array<mixed>|string>>
     */
    protected function roleRules(?int $roleId = null): array
    {
        return [
            'name' => $this->roleKeyRules($roleId),
            'label' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Get the validation rules used to validate a role key: lower-case
     * snake_case and unique on the web guard.
     *
     * @return array<int, Unique|ValidationRule|array<mixed>|string>
     */
    protected function roleKeyRules(?int $roleId = null): array
    {
        $unique = Rule::unique(Role::class, 'name')->where('guard_name', config('auth.defaults.guard'));

        return [
            'required',
            'string',
            'max:50',
            'regex:/^[a-z][a-z0-9]*(?:_[a-z0-9]+)*$/',
            $roleId === null ? $unique : $unique->ignore($roleId),
        ];
    }
}
