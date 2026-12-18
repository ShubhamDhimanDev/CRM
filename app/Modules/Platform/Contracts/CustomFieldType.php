<?php

namespace App\Modules\Platform\Contracts;

use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\CustomFieldStorage;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Models\CustomField;

/**
 * One custom field type (DES-0005 C6), registered in
 * `CustomFieldTypeRegistry`.
 *
 * A type maps onto one fixed storage (`storage()`) and one frontend input
 * and display component from the fixed sets in the registry, so packs and
 * extensions add types without frontend code. Extensions usually extend
 * `CustomFieldTypes\BaseType` or one of the core types.
 *
 * Values move through the type in two shapes: the stored value
 * (`toStorage()`, exactly what goes into the storage column) and the PHP
 * value (`fromStorage()`, what forms, exports and the audit log receive).
 * Null is the empty value in both shapes (an empty list for `Multi`); an
 * empty value deletes the stored row.
 */
interface CustomFieldType
{
    /**
     * The registry key, stored in `custom_fields.type`: lower-case
     * snake_case, at most 30 characters, for example `text` or `ext_acme_vin`.
     */
    public function key(): string;

    /**
     * The name admins see when choosing a type.
     */
    public function label(): string;

    public function storage(): CustomFieldStorage;

    /**
     * Whether the definition carries `options` (`{value, label, colour, archived}`).
     */
    public function usesOptions(): bool;

    /**
     * Validation of a definition's type settings, keyed from the definition's
     * root, for example `config.max_length` or `options.*.value`.
     *
     * @return array<string, list<mixed>>
     */
    public function configRules(): array;

    /**
     * Laravel rules for one submitted, non-empty value of the field.
     *
     * @param  mixed  $currentValue  The record's stored PHP value; it stays valid even when its option has since been archived
     * @return list<mixed>
     */
    public function valueRules(CustomField $field, mixed $currentValue = null): array;

    /**
     * The storage value of a validated submitted value: a string, numeric
     * string, `Y-m-d` string or bool for the single storages, a list of
     * strings for `Multi`; null (or an empty list) when the value is empty.
     */
    public function toStorage(mixed $value, CustomField $field): mixed;

    /**
     * The PHP value of a stored value; null (or an empty list) when nothing is stored.
     */
    public function fromStorage(mixed $stored, CustomField $field): mixed;

    /**
     * The filter operators the type supports (used by TASK-0029's filters).
     *
     * @return list<FilterOperator>
     */
    public function operators(): array;

    /**
     * A display string of a PHP value for documents, exports and the timeline.
     */
    public function format(mixed $value, CustomField $field, RegionalSettings $regional): string;

    /**
     * The frontend input component key (`CustomFieldTypeRegistry::INPUT_COMPONENTS`).
     */
    public function input(): string;

    /**
     * The frontend display component key (`CustomFieldTypeRegistry::DISPLAY_COMPONENTS`).
     */
    public function display(): string;
}
