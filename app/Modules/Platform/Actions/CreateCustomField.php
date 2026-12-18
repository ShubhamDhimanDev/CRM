<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\Concerns\CustomFieldValidationRules;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\CustomFieldData;
use App\Modules\Platform\Models\CustomField;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Defines a custom field on a record type (DES-0005 "Custom field service
 * and rules"). Audited as `platform.custom_field.created`.
 *
 * The entity must be a record type with custom fields, the key unique
 * within the entity and the type registered; the type validates `config`
 * and `options`. A concurrent create of the same key, which passes the
 * check but hits the unique (`entity`, `key`) index, is reported as the same
 * `key` error. The new field goes after the entity's other fields. The
 * memoised definitions are dropped at once and the shared cache is
 * forgotten after commit. The caller authorises
 * `platform.custom_field.update`; packs and `crm:install` pass a null actor.
 */
class CreateCustomField
{
    use CustomFieldValidationRules;

    public function __construct(
        private readonly RecordAudit $recordAudit,
        private readonly CustomFields $customFields,
    ) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work such as a pack
     *
     * @throws ValidationException keyed by definition attribute (`key`, `options.0.value`, ...)
     */
    public function handle(?User $actor, CustomFieldData $data): CustomField
    {
        return DB::transaction(function () use ($actor, $data): CustomField {
            $values = $data->toArray();

            Validator::make($values, $this->customFieldRules($data->entity, $data->type))->validate();

            $position = CustomField::query()->forEntity($data->entity)->max('position');

            try {
                $field = CustomField::query()->create([
                    ...$values,
                    'position' => is_numeric($position) ? (int) $position + 1 : 0,
                    'created_by' => $actor?->id,
                    'updated_by' => $actor?->id,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages([
                    'key' => __('validation.unique', ['attribute' => 'key']),
                ]);
            }

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.custom_field.created',
                subject: $field,
                subjectLabel: $field->label,
                after: [...$values, 'position' => $field->position],
                actorId: $actor?->id,
            ));

            $this->customFields->forgetMemoised();
            DB::afterCommit(fn () => $this->customFields->forget());

            return $field;
        });
    }
}
