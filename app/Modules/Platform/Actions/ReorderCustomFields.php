<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Models\CustomField;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sets the order of an entity's custom fields on forms and record pages
 * (DES-0005 "Layout"). The given ids must be exactly the entity's active
 * fields; archived fields keep their relative order after them. Audited
 * once as `platform.custom_field.reordered` with the changed positions
 * keyed by field key; an order that changes nothing records nothing. The
 * caller authorises `platform.custom_field.update`.
 */
class ReorderCustomFields
{
    public function __construct(
        private readonly RecordAudit $recordAudit,
        private readonly CustomFields $customFields,
    ) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work such as a pack
     * @param  list<int>  $fieldIds  The entity's active field ids in their new order
     *
     * @throws ValidationException keyed `fields` when the ids are not exactly the entity's active fields
     */
    public function handle(?User $actor, string $entity, array $fieldIds): void
    {
        DB::transaction(function () use ($actor, $entity, $fieldIds): void {
            $fields = CustomField::query()->forEntity($entity)->orderBy('position')->orderBy('id')->lockForUpdate()->get();

            $active = $fields->reject(fn (CustomField $field): bool => $field->isArchived());
            $activeIds = $active->modelKeys();

            if (count($fieldIds) !== count(array_unique($fieldIds)) || array_diff($fieldIds, $activeIds) !== [] || array_diff($activeIds, $fieldIds) !== []) {
                throw ValidationException::withMessages([
                    'fields' => __('List every active custom field of this record type exactly once.'),
                ]);
            }

            $order = [...$fieldIds, ...$fields->filter(fn (CustomField $field): bool => $field->isArchived())->modelKeys()];
            $byId = $fields->keyBy('id');
            $before = [];
            $after = [];

            foreach ($order as $position => $id) {
                $field = $byId->get($id);

                if ($field === null || $field->position === $position) {
                    continue;
                }

                $before[$field->key] = $field->position;
                $after[$field->key] = $position;

                $field->forceFill(['position' => $position, 'updated_by' => $actor?->id])->save();
            }

            if ($after === []) {
                return;
            }

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.custom_field.reordered',
                subjectLabel: $entity,
                before: $before,
                after: $after,
                context: ['entity' => $entity],
                actorId: $actor?->id,
            ));

            $this->customFields->forgetMemoised();
            DB::afterCommit(fn () => $this->customFields->forget());
        });
    }
}
