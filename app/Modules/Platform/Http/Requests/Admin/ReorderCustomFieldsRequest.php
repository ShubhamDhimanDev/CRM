<?php

namespace App\Modules\Platform\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the shape of a new field order. The route authorises
 * `platform.custom_field.update`; `ReorderCustomFields` checks that the ids
 * are exactly the record type's active fields.
 */
class ReorderCustomFieldsRequest extends FormRequest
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
            'fields' => ['present', 'array', 'list'],
            'fields.*' => ['integer'],
        ];
    }

    /**
     * @return list<int>
     */
    public function fieldIds(): array
    {
        /** @var list<int|string> $ids */
        $ids = $this->validated('fields');

        return array_map(intval(...), $ids);
    }
}
