<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\Concerns\CustomFieldValidationRules;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\CustomFieldData;
use App\Modules\Platform\Models\CustomField;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Changes a custom field's label, settings, options, required flag, help
 * text, group or "show on documents" flag (DES-0005 C4). Audited as
 * `platform.custom_field.updated` with the changed attributes only; a save
 * that changes nothing records nothing.
 *
 * A field's entity, key and type never change, and an option's `value`
 * stays once created: options are archived (`archived: true`), never
 * removed, so stored values and saved views keep resolving. The caller
 * authorises `platform.custom_field.update`.
 */
class UpdateCustomField
{
    use CustomFieldValidationRules;

    public function __construct(
        private readonly RecordAudit $recordAudit,
        private readonly CustomFields $customFields,
    ) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work such as a pack
     *
     * @throws ValidationException when the entity, key or type changes, an option is removed, or a value is invalid
     */
    public function handle(?User $actor, CustomField $field, CustomFieldData $data): CustomField
    {
        return DB::transaction(function () use ($actor, $field, $data): CustomField {
            $field = CustomField::query()->lockForUpdate()->findOrFail($field->id);

            $this->ensureFixedAttributesKept($field, $data);

            $values = $data->toArray();

            Validator::make($values, $this->customFieldRules($field->entity, $field->type, $field->id))->validate();

            $this->ensureOptionsKept($field, $data);

            $field->fill([...$values, 'updated_by' => $actor?->id]);
            $this->keepUnchangedJson($field, $values);
            $changed = array_values(array_diff(array_keys($field->getDirty()), ['updated_by']));

            if ($changed === []) {
                return $field;
            }

            $before = [];

            foreach ($changed as $attribute) {
                $before[$attribute] = $field->getOriginal($attribute);
            }

            $field->save();

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.custom_field.updated',
                subject: $field,
                subjectLabel: $field->label,
                before: $before,
                after: array_intersect_key($values, array_flip($changed)),
                actorId: $actor?->id,
            ));

            $this->customFields->forgetMemoised();
            DB::afterCommit(fn () => $this->customFields->forget());

            return $field;
        });
    }

    /**
     * @throws ValidationException
     */
    private function ensureFixedAttributesKept(CustomField $field, CustomFieldData $data): void
    {
        $messages = [];

        if ($data->entity !== $field->entity) {
            $messages['entity'] = __('The record type of a custom field cannot be changed.');
        }

        if ($data->key !== $field->key) {
            $messages['key'] = __('The key of a custom field cannot be changed.');
        }

        if ($data->type !== $field->type) {
            $messages['type'] = __('The type of a custom field cannot be changed.');
        }

        if ($messages !== []) {
            throw ValidationException::withMessages($messages);
        }
    }

    /**
     * Puts back settings and options that only differ in the order of their
     * keys: MySQL stores JSON objects with its own key order, which would
     * otherwise count, and be audited, as a change.
     *
     * @param  array<string, mixed>  $values
     */
    private function keepUnchangedJson(CustomField $field, array $values): void
    {
        foreach (['config', 'options'] as $attribute) {
            $original = $field->getOriginal($attribute);

            if ($this->withSortedKeys($original) === $this->withSortedKeys($values[$attribute])) {
                $field->setAttribute($attribute, $original);
            }
        }
    }

    private function withSortedKeys(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map($this->withSortedKeys(...), $value);
    }

    /**
     * @throws ValidationException when an existing option value is missing
     */
    private function ensureOptionsKept(CustomField $field, CustomFieldData $data): void
    {
        $kept = array_column($data->options ?? [], 'value');
        $removed = array_values(array_diff($field->optionValues(includeArchived: true), $kept));

        if ($removed !== []) {
            throw ValidationException::withMessages([
                'options' => __('Options cannot be removed; archive them instead. Missing: :values.', ['values' => implode(', ', $removed)]),
            ]);
        }
    }
}
