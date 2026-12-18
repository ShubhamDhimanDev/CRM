<?php

namespace App\Modules\Platform\Enums;

/**
 * Where a custom field type keeps its values (DES-0005 C1, C6).
 *
 * Every type maps onto exactly one of these: a typed column of
 * `custom_field_values` (one row per field and record) or the
 * `custom_field_multi_values` table (one row per selected option).
 */
enum CustomFieldStorage: string
{
    /**
     * `custom_field_values.value_string`, at most 255 characters.
     */
    case String = 'string';

    /**
     * `custom_field_values.value_number`, decimal(20, 6), passed as a numeric string.
     */
    case Number = 'number';

    /**
     * `custom_field_values.value_date`, written as a `Y-m-d` string.
     */
    case Date = 'date';

    /**
     * `custom_field_values.value_bool`.
     */
    case Boolean = 'boolean';

    /**
     * `custom_field_multi_values.value`: a list of option values of at most 64 characters each.
     */
    case Multi = 'multi';

    /**
     * The `custom_field_values` column this storage writes; null for `Multi`.
     */
    public function column(): ?string
    {
        return match ($this) {
            self::String => 'value_string',
            self::Number => 'value_number',
            self::Date => 'value_date',
            self::Boolean => 'value_bool',
            self::Multi => null,
        };
    }
}
