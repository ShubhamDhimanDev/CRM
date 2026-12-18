<?php

namespace App\Modules\Platform\Contracts\CustomFieldTypes;

use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\CustomFieldStorage;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Models\CustomField;

/**
 * One option of the field's `options`, stored by option `value` in
 * `value_string`, so option labels can be renamed (DES-0005 C4).
 */
class SelectType extends BaseType
{
    public function key(): string
    {
        return 'select';
    }

    public function label(): string
    {
        return __('Select');
    }

    public function storage(): CustomFieldStorage
    {
        return CustomFieldStorage::String;
    }

    public function usesOptions(): bool
    {
        return true;
    }

    public function configRules(): array
    {
        return $this->optionRules();
    }

    public function valueRules(CustomField $field, mixed $currentValue = null): array
    {
        return ['string', $this->optionRule($field, is_string($currentValue) ? [$currentValue] : [])];
    }

    public function toStorage(mixed $value, CustomField $field): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    public function format(mixed $value, CustomField $field, RegionalSettings $regional): string
    {
        return is_string($value) ? ($field->optionLabel($value) ?? $value) : '';
    }

    public function operators(): array
    {
        return [FilterOperator::Equals, FilterOperator::NotEquals, FilterOperator::IsAnyOf, FilterOperator::Empty, FilterOperator::NotEmpty];
    }

    public function input(): string
    {
        return 'select';
    }

    public function display(): string
    {
        return 'badge';
    }
}
