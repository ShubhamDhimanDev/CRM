<?php

namespace App\Modules\Platform\Http\Requests\Admin;

use App\Modules\Platform\Data\InvitationData;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates an invitation (DES-0003 "Users and invitations"). The route
 * authorises `platform.user.invite`; `InviteUser` checks the delegation
 * limits, the roles, the teams and that the email is free on fresh data.
 */
class InviteUserRequest extends FormRequest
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
            'email' => ['required', 'string', 'email', 'max:255'],
            'name' => ['nullable', 'string', 'max:255'],
            'roles' => ['required', 'list'],
            'roles.*' => ['required', 'string', 'max:125', 'distinct'],
            'teams' => ['present', 'list'],
            'teams.*' => ['required', 'integer', 'distinct'],
            'primary_team_id' => ['nullable', 'integer', 'required_with:teams.0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'roles.required' => __('Choose at least one role.'),
        ];
    }

    /**
     * The validated input as the Action's data.
     */
    public function toData(): InvitationData
    {
        /** @var array{email: string, name?: string|null, roles?: list<string>|null, teams?: list<int|string>|null, primary_team_id?: int|string|null} $validated */
        $validated = $this->validated();

        return InvitationData::fromValidated($validated);
    }
}
