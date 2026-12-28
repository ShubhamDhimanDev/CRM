<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\Concerns\HasCustomFields;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Contracts\CustomFieldType;
use App\Modules\Platform\Contracts\CustomFieldTypes\DateType;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Enums\CustomFieldStorage;
use App\Modules\Platform\Events\CustomFieldValuesSaved;
use App\Modules\Platform\Models\CustomField;
use App\Modules\Platform\Models\CustomFieldMultiValue;
use App\Modules\Platform\Models\CustomFieldValue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as ValidatorInstance;
use LogicException;

/**
 * Validates and stores a record's custom field values (DES-0005 "Custom
 * field service and rules", "Writes").
 *
 * `$values` is keyed by field key; keys left out keep their stored values.
 * Each submitted value is validated by its type and options; errors are
 * keyed `custom_fields.<key>`, like `CustomFields::rulesFor()`, so a form
 * shows them next to the field. An unknown key is an error; a key of an
 * archived field is ignored (the field is hidden from forms). A required
 * field must hold a value after the save, whether submitted now or stored
 * before.
 *
 * Single values are upserted on the unique (`field_id`, `entity_id`)
 * (ADR-0007) and an emptied value deletes its row; multi-select values add
 * and delete one row per option. One audit entry
 * `<entity>.custom_fields_updated` records the changed keys with their
 * values before and after, and `CustomFieldValuesSaved` is dispatched after
 * commit; a save that changes nothing does neither.
 *
 * Owning modules call it inside their create/update Action's transaction
 * (or through `HasCustomFields::saveCustomFields()`); the caller authorises
 * the record type's update permission on the record.
 */
class SaveCustomFieldValues
{
    public const string AUDIT_VERB = 'custom_fields_updated';

    public function __construct(
        private readonly RecordAudit $recordAudit,
        private readonly CustomFields $customFields,
    ) {}

    /**
     * @param  Model  $record  A saved record whose model uses `HasCustomFields`
     * @param  array<string, mixed>  $values  PHP values keyed by field key; null, '' or [] empties a field
     * @param  User|null  $actor  The user making the change; null for system work such as an import job without a user
     * @param  bool  $requiresAll  Whether required fields must hold a value after the save; false for captured leads, which nobody can correct
     * @return list<string> The keys whose values changed
     *
     * @throws ValidationException keyed `custom_fields.<key>`
     * @throws LogicException when the record cannot hold custom fields or a type breaks its storage contract
     */
    public function handle(Model $record, array $values, ?User $actor = null, bool $requiresAll = true): array
    {
        if (! in_array(HasCustomFields::class, class_uses_recursive($record), true)) {
            throw new LogicException('['.$record::class.'] does not use '.HasCustomFields::class.'.');
        }

        if (! $record->exists) {
            throw new LogicException('Save the record before its custom field values.');
        }

        return DB::transaction(function () use ($record, $values, $actor, $requiresAll): array {
            $entity = $record->getMorphClass();
            $fields = $this->customFields->definitions($entity, withArchived: true)->keyBy('key');
            $active = $fields->reject(fn (CustomField $field): bool => $field->isArchived());
            $current = $this->currentValues($record, $active);

            $submitted = array_intersect_key($values, $active->all());

            $this->validate($submitted, array_diff_key($values, $fields->all()), $active, $current, $requiresAll);

            $changes = $this->write($record, $submitted, $active, $current);

            if ($changes === []) {
                return [];
            }

            $this->recordAudit->handle(new AuditEntry(
                event: $entity.'.'.self::AUDIT_VERB,
                subject: $record,
                before: array_map(fn (array $change): mixed => $change['before'], $changes),
                after: array_map(fn (array $change): mixed => $change['after'], $changes),
                actorId: $actor?->id,
            ));

            $changedKeys = array_keys($changes);
            DB::afterCommit(fn () => CustomFieldValuesSaved::dispatch($entity, (int) $record->getKey(), $changedKeys));

            return $changedKeys;
        });
    }

    /**
     * @param  array<string, mixed>  $submitted  Values of active fields
     * @param  array<array-key, mixed>  $unknown  Values whose key names no field
     * @param  Collection<string, CustomField>  $active
     * @param  array<string, mixed>  $current
     *
     * @throws ValidationException
     */
    private function validate(array $submitted, array $unknown, Collection $active, array $current, bool $requiresAll): void
    {
        $rules = [];
        $attributes = [];

        foreach ($active as $key => $field) {
            $attributes['custom_fields.'.$key] = $field->label;

            if (array_key_exists($key, $submitted) && ! self::isEmpty($submitted[$key])) {
                $rules['custom_fields.'.$key] = ['bail', ...$field->fieldType()->valueRules($field, $current[$key] ?? null)];
            }
        }

        $validator = Validator::make(['custom_fields' => $submitted], $rules, [], $attributes);

        $validator->after(function (ValidatorInstance $validator) use ($submitted, $unknown, $active, $current, $requiresAll): void {
            foreach (array_keys($unknown) as $key) {
                $validator->errors()->add('custom_fields.'.$key, __('There is no custom field with this key.'));
            }

            foreach ($active as $key => $field) {
                $value = array_key_exists($key, $submitted) ? $submitted[$key] : ($current[$key] ?? null);

                if ($requiresAll && $field->is_required && self::isEmpty($value) && ! $validator->errors()->has('custom_fields.'.$key)) {
                    $validator->errors()->add('custom_fields.'.$key, __('validation.required', ['attribute' => $field->label]));
                }
            }
        });

        $validator->validate();
    }

    /**
     * Writes the changed values and returns them keyed by field key.
     *
     * @param  array<string, mixed>  $submitted
     * @param  Collection<string, CustomField>  $active
     * @param  array<string, mixed>  $current
     * @return array<string, array{before: mixed, after: mixed}>
     */
    private function write(Model $record, array $submitted, Collection $active, array $current): array
    {
        $changes = [];
        $upserts = [];
        $emptied = [];

        foreach ($submitted as $key => $value) {
            $field = $active->get($key);

            if ($field === null) {
                continue;
            }

            $type = $field->fieldType();
            $storage = $type->storage();
            $stored = self::isEmpty($value) ? null : $type->toStorage($value, $field);

            $this->assertStorageShape($type, $stored);

            $after = $type->fromStorage($stored, $field);

            if ($after === ($current[$key] ?? null)) {
                continue;
            }

            $changes[$key] = ['before' => $current[$key] ?? null, 'after' => $after];

            if ($storage === CustomFieldStorage::Multi) {
                /** @var list<string> $selected */
                $selected = is_array($stored) ? $stored : [];
                $this->writeMulti($record, $field, $selected);
            } elseif ($stored === null) {
                $emptied[] = $field->id;
            } else {
                $upserts[] = [
                    'field_id' => $field->id,
                    'entity_id' => $record->getKey(),
                    'value_string' => $storage === CustomFieldStorage::String ? $stored : null,
                    'value_number' => $storage === CustomFieldStorage::Number ? $stored : null,
                    'value_date' => $storage === CustomFieldStorage::Date ? $stored : null,
                    'value_bool' => $storage === CustomFieldStorage::Boolean ? $stored : null,
                ];
            }
        }

        if ($upserts !== []) {
            CustomFieldValue::query()->upsert($upserts, ['field_id', 'entity_id'], ['value_string', 'value_number', 'value_date', 'value_bool']);
        }

        if ($emptied !== []) {
            CustomFieldValue::query()->where('entity_id', $record->getKey())->whereIn('field_id', $emptied)->delete();
        }

        if ($changes !== []) {
            $record->unsetRelation('customFieldValues');
            $record->unsetRelation('customFieldMultiValues');
        }

        return $changes;
    }

    /**
     * Replaces the record's selected options of one multi-select field. A
     * concurrent save that added the same option first hits the unique
     * (`field_id`, `entity_id`, `value`) index; that is reported under the
     * field's key instead of a server error.
     *
     * @param  list<string>  $selected
     *
     * @throws ValidationException
     */
    private function writeMulti(Model $record, CustomField $field, array $selected): void
    {
        $rows = CustomFieldMultiValue::query()->where('field_id', $field->id)->where('entity_id', $record->getKey());

        (clone $rows)->when($selected !== [], fn ($query) => $query->whereNotIn('value', $selected))->delete();

        $existing = (clone $rows)->pluck('value')->all();
        $added = array_values(array_diff($selected, $existing));

        if ($added === []) {
            return;
        }

        try {
            CustomFieldMultiValue::query()->insert(array_map(fn (string $value): array => [
                'field_id' => $field->id,
                'entity_id' => $record->getKey(),
                'value' => $value,
            ], $added));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'custom_fields.'.$field->key => __('The :attribute field was changed by someone else at the same time. Reload and try again.', ['attribute' => $field->label]),
            ]);
        }
    }

    /**
     * The record's stored PHP values of the given fields, read fresh from the database.
     *
     * @param  Collection<string, CustomField>  $fields
     * @return array<string, mixed>
     */
    private function currentValues(Model $record, Collection $fields): array
    {
        if ($fields->isEmpty()) {
            return [];
        }

        $ids = $fields->pluck('id')->all();

        $singles = CustomFieldValue::query()->where('entity_id', $record->getKey())->whereIn('field_id', $ids)->get()->keyBy('field_id');
        $multis = CustomFieldMultiValue::query()->where('entity_id', $record->getKey())->whereIn('field_id', $ids)->get()->groupBy('field_id');

        $values = [];

        foreach ($fields as $key => $field) {
            $type = $field->fieldType();

            $stored = $type->storage() === CustomFieldStorage::Multi
                ? $multis->get($field->id)?->pluck('value')->all() ?? []
                : $singles->get($field->id)?->storedValue($type->storage());

            $values[$key] = $type->fromStorage($stored, $field);
        }

        return $values;
    }

    /**
     * Guards the storage columns against a type (often an extension's) that
     * returns a value its storage cannot hold (DES-0005: exactly one typed
     * column per row, filled by the type's `toStorage()`).
     *
     * @throws LogicException
     */
    private function assertStorageShape(CustomFieldType $type, mixed $stored): void
    {
        $valid = match ($type->storage()) {
            CustomFieldStorage::String => $stored === null || (is_string($stored) && mb_strlen($stored) <= 255),
            CustomFieldStorage::Number => $stored === null || (is_string($stored) && is_numeric($stored)),
            CustomFieldStorage::Date => $stored === null || (is_string($stored) && DateType::isDate($stored)),
            CustomFieldStorage::Boolean => $stored === null || is_bool($stored),
            CustomFieldStorage::Multi => $stored === null || (is_array($stored) && array_is_list($stored) && array_all(
                $stored,
                fn (mixed $item): bool => is_string($item) && $item !== '' && mb_strlen($item) <= 64,
            )),
        };

        if (! $valid) {
            throw new LogicException("Custom field type [{$type->key()}] returned a value its {$type->storage()->value} storage cannot hold.");
        }
    }

    /**
     * Null, a blank string and an empty list are empty; `false` and `0` are values.
     */
    private static function isEmpty(mixed $value): bool
    {
        return $value === null || $value === [] || (is_string($value) && trim($value) === '');
    }
}
