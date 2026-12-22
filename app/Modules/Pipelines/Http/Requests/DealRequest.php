<?php

namespace App\Modules\Pipelines\Http\Requests;

use App\Modules\Pipelines\Actions\DealRules;
use App\Modules\Pipelines\Enums\DealPriority;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The deal edit form's shape: title, value, priority, custom field values
 * (checked by `SaveCustomFieldValues` against each field's rules) and tag
 * names. `UpdateDeal` checks title and value again. The controller
 * authorises.
 */
class DealRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:'.DealRules::TITLE_MAX],
            'value' => ['nullable', 'string', 'max:30'],
            'priority' => ['required', Rule::enum(DealPriority::class)],
            'custom_fields' => ['sometimes', 'array'],
            'tags' => ['sometimes', 'array', 'max:50'],
            'tags.*' => ['string', 'max:50'],
        ];
    }

    public function value(): ?string
    {
        $value = $this->validated('value');

        return is_string($value) ? $value : null;
    }

    public function priority(): DealPriority
    {
        return DealPriority::from($this->string('priority')->toString());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function customFieldValues(): ?array
    {
        $values = $this->validated('custom_fields');

        return is_array($values) ? $values : null;
    }

    /**
     * @return list<string>|null
     */
    public function tagNames(): ?array
    {
        $tags = $this->validated('tags');

        return is_array($tags) ? array_values(array_filter($tags, is_string(...))) : null;
    }
}
