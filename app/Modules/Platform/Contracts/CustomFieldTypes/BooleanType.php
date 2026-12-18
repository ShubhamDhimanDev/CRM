<?php

namespace App\Modules\Platform\Contracts\CustomFieldTypes;

use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\CustomFieldStorage;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Models\CustomField;

/**
 * Yes or no, stored in `value_bool`. `false` is a value; only null is empty,
 * so "not answered" stays distinct from "no".
 */
class BooleanType extends BaseType
{
    public function key(): string
    {
        return 'boolean';
    }

    public function label(): string
    {
        return __('Yes / no');
    }

    public function storage(): CustomFieldStorage
    {
        return CustomFieldStorage::Boolean;
    }

    public function valueRules(CustomField $field, mixed $currentValue = null): array
    {
        return ['boolean'];
    }

    public function toStorage(mixed $value, CustomField $field): ?bool
    {
        return $value === null || $value === '' ? null : filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function fromStorage(mixed $stored, CustomField $field): ?bool
    {
        return $stored === null ? null : (bool) $stored;
    }

    public function format(mixed $value, CustomField $field, RegionalSettings $regional): string
    {
        return match ($value) {
            true => __('Yes'),
            false => __('No'),
            default => '',
        };
    }

    public function operators(): array
    {
        return [FilterOperator::IsTrue, FilterOperator::IsFalse, FilterOperator::Empty];
    }

    public function input(): string
    {
        return 'checkbox';
    }

    public function display(): string
    {
        return 'yes-no';
    }
}
