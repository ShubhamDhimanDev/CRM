<?php

namespace App\Modules\Portal\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SignInLinkRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['email' => ['required', 'string', 'email', 'max:255']];
    }
}
