<?php

namespace App\Modules\Pipelines\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The change-owner form: an owner (none for the unassigned queue) and a
 * team (none for the owner's primary team). `ChangeDealOwner` checks the
 * owner is active. The controller authorises.
 */
class DealOwnerRequest extends FormRequest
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
            'owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
        ];
    }
}
