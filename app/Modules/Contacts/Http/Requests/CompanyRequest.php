<?php

namespace App\Modules\Contacts\Http\Requests;

use App\Modules\Contacts\Actions\SaveCompany;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The company form: details, custom field values (checked by
 * `SaveCustomFieldValues`) and tag names. The controller authorises.
 */
class CompanyRequest extends FormRequest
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
            ...SaveCompany::rules(),
            'custom_fields' => ['sometimes', 'array'],
            'tags' => ['sometimes', 'array', 'max:50'],
            'tags.*' => ['string', 'max:50'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function details(): array
    {
        return array_intersect_key($this->validated(), SaveCompany::rules());
    }

    /**
     * @return array<string, mixed>|null Null when the form sent none
     */
    public function customFieldValues(): ?array
    {
        $values = $this->validated('custom_fields');

        return is_array($values) ? $values : null;
    }

    /**
     * @return list<string>|null Null when the form sent none
     */
    public function tagNames(): ?array
    {
        $tags = $this->validated('tags');

        return is_array($tags) ? array_values(array_filter($tags, is_string(...))) : null;
    }
}
