<?php

namespace App\Modules\Platform\Contracts\CustomFieldTypes;

use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\CustomFieldStorage;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Models\CustomField;

/**
 * Any number (up to `config.max_selections`) of the field's options, one
 * `custom_field_multi_values` row per selected option `value`. The PHP value
 * is a list of option values in the order of the field's options.
 */
class MultiSelectType extends BaseType
{
    public function key(): string
    {
        return 'multi_select';
    }

    public function label(): string
    {
        return __('Multi-select');
    }

    public function storage(): CustomFieldStorage
    {
        return CustomFieldStorage::Multi;
    }

    public function usesOptions(): bool
    {
        return true;
    }

    public function configRules(): array
    {
        return [
            ...$this->optionRules(),
            'config.max_selections' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_OPTIONS],
        ];
    }

    public function valueRules(CustomField $field, mixed $currentValue = null): array
    {
        $current = is_array($currentValue) ? array_values(array_filter($currentValue, is_string(...))) : [];
        $rules = ['array', 'list', $this->optionRule($field, $current)];
        $maxSelections = $field->configValue('max_selections');

        if (is_int($maxSelections)) {
            $rules[] = 'max:'.$maxSelections;
        }

        return $rules;
    }

    /**
     * @return list<string>
     */
    public function toStorage(mixed $value, CustomField $field): array
    {
        if (! is_array($value)) {
            return [];
        }

        return $this->ordered($field, array_filter($value, fn (mixed $item): bool => is_string($item) && $item !== ''));
    }

    /**
     * @return list<string>
     */
    public function fromStorage(mixed $stored, CustomField $field): array
    {
        return is_array($stored) ? $this->ordered($field, array_filter($stored, is_string(...))) : [];
    }

    public function format(mixed $value, CustomField $field, RegionalSettings $regional): string
    {
        if (! is_array($value)) {
            return '';
        }

        $labels = [];

        foreach ($value as $item) {
            if (is_string($item)) {
                $labels[] = $field->optionLabel($item) ?? $item;
            }
        }

        return implode(', ', $labels);
    }

    public function operators(): array
    {
        return [FilterOperator::HasAnyOf, FilterOperator::HasAllOf, FilterOperator::HasNoneOf, FilterOperator::Empty, FilterOperator::NotEmpty];
    }

    public function input(): string
    {
        return 'multi-select';
    }

    public function display(): string
    {
        return 'badges';
    }

    /**
     * Unique values in the order of the field's options (archived included);
     * values the field does not know come last.
     *
     * @param  array<array-key, string>  $values
     * @return list<string>
     */
    private function ordered(CustomField $field, array $values): array
    {
        $values = array_values(array_unique($values));
        $known = array_values(array_intersect($field->optionValues(includeArchived: true), $values));

        return [...$known, ...array_values(array_diff($values, $known))];
    }
}
