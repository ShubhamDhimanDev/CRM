<?php

namespace App\Modules\Platform\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the label and description of a new or existing role. The route
 * authorises `platform.role.update`; the role Actions check that the label
 * is free.
 */
class RoleDetailsRequest extends FormRequest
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
            'label' => ['required', 'string', 'max:100'],
            'description' => ['present', 'nullable', 'string', 'max:255'],
        ];
    }

    public function label(): string
    {
        return $this->string('label')->toString();
    }

    public function description(): ?string
    {
        $description = $this->validated('description');

        return is_string($description) ? $description : null;
    }
}
