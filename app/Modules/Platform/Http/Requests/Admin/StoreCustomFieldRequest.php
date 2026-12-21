<?php

namespace App\Modules\Platform\Http\Requests\Admin;

use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Models\CustomField;
use Illuminate\Support\Str;

/**
 * Validates a new custom field of the record type in the address. An empty
 * key is made from the label. `CreateCustomField` validates again.
 */
class StoreCustomFieldRequest extends CustomFieldRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return $this->customFieldRules($this->entity(), $this->fieldType());
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $this->merge([
            'entity' => $this->entity(),
            'key' => $this->fieldKey() === '' ? $this->keyFromLabel() : $this->input('key'),
        ]);
    }

    protected function entity(): string
    {
        $entity = $this->route('entity');

        return is_string($entity) ? $entity : '';
    }

    protected function fieldType(): string
    {
        $type = $this->input('type');

        return is_string($type) ? $type : '';
    }

    protected function fieldKey(): string
    {
        $key = $this->input('key');

        return is_string($key) ? $key : '';
    }

    /**
     * A free key such as `delivery_date`; keys start with a letter.
     */
    private function keyFromLabel(): string
    {
        $label = $this->input('label');
        $label = is_string($label) ? $label : '';

        $taken = array_values(
            app(CustomFields::class)->definitions($this->entity(), withArchived: true)
                ->map(fn (CustomField $field): string => $field->key)
                ->all(),
        );

        return $this->freeSlug(preg_match('/^\d/', Str::slug($label, '_')) === 1 ? 'field '.$label : $label, 'field', $taken);
    }
}
