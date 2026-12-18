<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Models\CustomField;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Archives a custom field (DES-0005 C4): it disappears from forms, lists
 * and filters, and its stored values are kept for the audit history and a
 * later `RestoreCustomField`. Fields are never deleted in Phase 1. Audited
 * as `platform.custom_field.archived`; archiving an archived field changes
 * nothing. The caller authorises `platform.custom_field.update`.
 */
class ArchiveCustomField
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

            if ($field->isArchived()) {
                return $field;
            }

            $field->forceFill(['archived_at' => CarbonImmutable::now(), 'updated_by' => $actor?->id])->save();

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.custom_field.archived',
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
