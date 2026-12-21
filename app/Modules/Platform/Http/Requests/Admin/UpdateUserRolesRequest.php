<?php

namespace App\Modules\Platform\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the roles a user holds afterwards. The route authorises
 * `platform.user.update`; `UpdateUserRoles` checks that the roles exist,
 * the delegation limits and the last-Owner guard on fresh data.
 */
class UpdateUserRolesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'roles' => ['present', 'list'],
            'roles.*' => ['required', 'string', 'max:125', 'distinct'],
        ];
    }

    /**
     * @return list<string>
     */
    public function roleNames(): array
    {
        /** @var list<string> $roles */
        $roles = $this->validated('roles');

        return $roles;
    }
}
