<?php

namespace App\Modules\Platform\Http\Requests\Admin;

use App\Modules\Platform\Models\CustomField;
use Illuminate\Support\Arr;

/**
 * Validates changes to a custom field. Its record type, key and type never
 * change (DES-0005 C4), so they come from the field, not from the form.
 * `UpdateCustomField` validates again and refuses removed options.
 */
class UpdateCustomFieldRequest extends CustomFieldRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return Arr::except(
            $this->customFieldRules($this->entity(), $this->fieldType(), $this->customField()->id),
            ['entity', 'key', 'type'],
        );
    }

    protected function entity(): string
    {
        return $this->customField()->entity;
    }

    protected function fieldType(): string
    {
        return $this->customField()->type;
    }

    protected function fieldKey(): string
    {
        return $this->customField()->key;
    }

    private function customField(): CustomField
    {
        $field = $this->route('customField');
        abort_unless($field instanceof CustomField, 404);

        return $field;
    }
}
