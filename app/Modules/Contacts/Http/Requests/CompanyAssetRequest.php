<?php

namespace App\Modules\Contacts\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The form of something a company owns. `SaveCompanyAsset` checks the
 * values. The controller authorises.
 */
class CompanyAssetRequest extends FormRequest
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
            'identifier' => ['nullable', 'string', 'max:255'],
            'name' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'custom_fields' => ['sometimes', 'array'],
        ];
    }

    public function text(string $key): ?string
    {
        $value = $this->validated($key);

        return is_string($value) ? $value : null;
    }

    /**
     * @return array<string, mixed>|null Null when the form sent none
     */
    public function customFieldValues(): ?array
    {
        $values = $this->validated('custom_fields');

        return is_array($values) ? $values : null;
    }
}
