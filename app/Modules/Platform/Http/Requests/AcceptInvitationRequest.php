<?php

namespace App\Modules\Platform\Http\Requests;

use App\Concerns\PasswordValidationRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the name and password chosen on the invitation acceptance page
 * (DES-0003 "Users and invitations"). The email comes from the invitation
 * and is not editable; `AcceptInvitation` checks the token.
 */
class AcceptInvitationRequest extends FormRequest
{
    use PasswordValidationRules;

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
            'name' => ['required', 'string', 'max:255'],
            'password' => $this->passwordRules(),
        ];
    }
}
