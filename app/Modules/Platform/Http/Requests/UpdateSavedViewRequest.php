<?php

namespace App\Modules\Platform\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a change to a saved view: a new name, a new list state, or
 * both. A state part left out keeps what the view saved; a part sent empty
 * clears it. The controller authorises the view.
 */
class UpdateSavedViewRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'filters' => ['nullable'],
            'sort' => ['nullable', 'string', 'max:110'],
            'columns' => ['nullable'],
        ];
    }

    public function newName(): ?string
    {
        return $this->has('name') ? $this->string('name')->toString() : null;
    }

    /**
     * Whether the request changes the saved state.
     */
    public function changesState(): bool
    {
        return $this->hasAny(['filters', 'sort', 'columns']);
    }

    /**
     * @return array<string, mixed>
     */
    public function listInput(): array
    {
        return $this->only(array_values(array_filter(['filters', 'sort', 'columns'], fn (string $part): bool => $this->has($part))));
    }
}
