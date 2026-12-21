<?php

namespace App\Modules\Platform\Contracts;

use App\Modules\Platform\Models\CustomField;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Reads custom field definitions and values (DES-0005 "Custom field service
 * and rules").
 *
 * All definitions come from one cache entry, memoised for the current
 * request or job. Owning modules add `rulesFor()` and `attributesFor()` to
 * their Form Requests and call `Actions\SaveCustomFieldValues` inside their
 * create/update Action's transaction; models read values through
 * `Concerns\HasCustomFields`.
 */
interface CustomFields
{
    /**
     * The entity's fields in layout order (`position`, then id). Archived
     * fields are left out unless asked for.
     *
     * @param  string  $entity  A record type alias, for example `pipelines.deal`
     * @return Collection<int, CustomField>
     */
    public function definitions(string $entity, bool $withArchived = false): Collection;

    /**
     * The entity's field with this key, archived or not; null when there is none.
     */
    public function field(string $entity, string $key): ?CustomField;

    /**
     * Validation rules for a form that includes the entity's custom fields,
     * keyed `custom_fields.<key>`: required fields are `required`, the rest
     * `nullable`, plus each type's value rules. Pass the record on update so
     * its current values stay valid after their option is archived.
     *
     * @return array<string, list<mixed>>
     */
    public function rulesFor(string $entity, ?Model $record = null): array;

    /**
     * Field labels keyed `custom_fields.<key>`, for validation messages.
     *
     * @return array<string, string>
     */
    public function attributesFor(string $entity): array;

    /**
     * The record's PHP values of its entity's active fields, keyed by field
     * key: null (an empty list for multi-select) when no value is stored.
     * Uses the record's loaded value relations, so eager-load
     * `customFieldValues` and `customFieldMultiValues` for lists.
     *
     * @return array<string, mixed>
     */
    public function valuesFor(Model $record): array;

    /**
     * The entity's active fields in layout order, as the frontend's
     * `CustomFieldInputs` and `CustomFieldValues` take them (TASK-0030); the
     * values themselves are `valuesFor()`. Pass the record when there is
     * one, so an archived option it still has is included. Relative date
     * limits are resolved to dates in the install timezone.
     *
     * @return list<array{key: string, label: string, input: string, display: string, isRequired: bool, helpText: string|null, group: string|null, options: list<array{value: string, label: string, colour: string|null, archived: bool}>, limits: array{maxLength: int|null, min: string|null, max: string|null, decimals: int|null, maxSelections: int|null}}>
     */
    public function layoutFor(string $entity, ?Model $record = null): array;

    /**
     * The record's values of the fields flagged "show on documents", for
     * quote and invoice PDFs (DES-0005, REQ-0001 #44): active fields only,
     * in layout order, each formatted for display with the install's
     * regional settings by its type (`CustomFieldType::format()`). Fields
     * without a value are left out, and a record type not registered with
     * `onDocuments` returns none.
     *
     * @return list<array{key: string, label: string, value: string}>
     */
    public function documentValues(Model $record): array;

    /**
     * Forgets the cached and memoised definitions; the definition Actions
     * call it after commit.
     */
    public function forget(): void;

    /**
     * Drops the definitions memoised in this request or job but keeps the
     * shared cache; called when a database transaction rolls back.
     */
    public function forgetMemoised(): void;
}
