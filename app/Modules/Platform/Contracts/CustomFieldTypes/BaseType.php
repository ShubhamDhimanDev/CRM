<?php

namespace App\Modules\Platform\Contracts\CustomFieldTypes;

use App\Modules\Platform\Contracts\CustomFieldType;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Models\CustomField;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

/**
 * Defaults for custom field types (DES-0005 C6): no options, no type
 * settings, stored values read back unchanged and formatted as text.
 * Extensions extend it, or one of the core types, to add a type.
 */
abstract class BaseType implements CustomFieldType
{
    /**
     * Option values: lower-case slugs of at most 64 characters, so they fit
     * `custom_field_multi_values.value` (DES-0005 schema).
     */
    public const string OPTION_VALUE_PATTERN = '/^[a-z0-9]+(?:[_-][a-z0-9]+)*$/';

    /**
     * The most options one field may have.
     */
    public const int MAX_OPTIONS = 200;

    public function usesOptions(): bool
    {
        return false;
    }

    public function configRules(): array
    {
        return [];
    }

    public function fromStorage(mixed $stored, CustomField $field): mixed
    {
        return $stored;
    }

    public function format(mixed $value, CustomField $field, RegionalSettings $regional): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Validation of `options` for the select types: a list of
     * `{value, label, colour, archived}` with unique slug values.
     *
     * @return array<string, list<mixed>>
     */
    protected function optionRules(): array
    {
        return [
            'options' => ['required', 'array', 'list', 'min:1', 'max:'.self::MAX_OPTIONS],
            'options.*' => ['array:value,label,colour,archived'],
            'options.*.value' => ['required', 'string', 'max:64', 'regex:'.self::OPTION_VALUE_PATTERN, 'distinct'],
            'options.*.label' => ['required', 'string', 'max:100'],
            'options.*.colour' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'options.*.archived' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * The `in` rule for option values: the field's active options plus the
     * record's current values, which stay valid after their option is archived.
     *
     * @param  list<string>  $currentValues
     */
    protected function optionRule(CustomField $field, array $currentValues): In
    {
        return Rule::in(array_values(array_unique([...$field->optionValues(), ...$currentValues])));
    }
}
