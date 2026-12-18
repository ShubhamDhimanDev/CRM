<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Models\CustomField;
use Illuminate\Support\Facades\DB;

/**
 * Brings an archived custom field back (DES-0005 C4), with the values its
 * records kept. Audited as `platform.custom_field.restored`; restoring an
 * active field changes nothing. The caller authorises
 * `platform.custom_field.update`.
 */
class RestoreCustomField
{
    public function __construct(
        private readonly RecordAudit $recordAudit,
        private readonly CustomFields $customFields,
    ) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work
     */
    public function handle(?User $actor, CustomField $field): CustomField
    {
        return DB::transaction(function () use ($actor, $field): CustomField {
            $field = CustomField::query()->lockForUpdate()->findOrFail($field->id);

            if (! $field->isArchived()) {
                return $field;
            }

            $field->forceFill(['archived_at' => null, 'updated_by' => $actor?->id])->save();

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.custom_field.restored',
                subject: $field,
                subjectLabel: $field->label,
                actorId: $actor?->id,
            ));

            $this->customFields->forgetMemoised();
            DB::afterCommit(fn () => $this->customFields->forget());

            return $field;
        });
    }
}
