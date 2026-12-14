<?php

namespace App\Modules\Platform\Contracts\Concerns;

use App\Modules\Platform\Models\Role;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * Validation rules for a role's key, label and description (DES-0003 "Roles"),
 * used by the role Actions and by the roles admin Form Requests. A role's key
 * never changes after creation (D5); `UpdateRole` refuses a changed key.
 */
trait RoleValidationRules
{
    /**
     * Get the validation rules used to validate a role.
     *
     * @return array<string, array<int, Closure|Unique|ValidationRule|array<mixed>|string>>
     */
    protected function roleRules(?int $roleId = null): array
    {
        return [
            'name' => $this->roleKeyRules($roleId),
            'label' => ['required', 'string', 'max:100', $this->distinctRoleLabel($roleId)],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * A label no other role uses, compared case-insensitively with `lower()`
     * on both sides, so it behaves the same on SQLite and MySQL (DES-0003
     * amendment 2026-12-14, D5).
     *
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    protected function distinctRoleLabel(?int $roleId = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($roleId): void {
            if (! is_string($value)) {
                return;
            }

            $taken = Role::query()
                ->where('guard_name', config('auth.defaults.guard'))
                ->whereRaw('lower(label) = lower(?)', [$value])
                ->when($roleId !== null, fn (Builder $roles) => $roles->whereKeyNot($roleId))
                ->exists();

            if ($taken) {
                $fail(__('Another role already uses this label.'));
            }
        };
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
