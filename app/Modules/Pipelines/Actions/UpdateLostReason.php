<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Pipelines\Models\LostReason;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Renames a lost reason and sets whether it needs a note (DES-0007
 * "Pipelines", #35). Deals already lost for it show the new label; their
 * timelines keep the old one. Audited through `RecordsAudit`. The caller
 * authorises `pipelines.pipeline.update`.
 */
class UpdateLostReason
{
    public function __construct(private readonly LostReasonRules $rules) {}

    /**
     * @throws ValidationException keyed `label`
     */
    public function handle(?User $actor, LostReason $reason, string $label, bool $requiresNote): LostReason
    {
        $label = $this->rules->label($label);

        return DB::transaction(function () use ($reason, $label, $requiresNote): LostReason {
            $reason = LostReason::query()->lockForUpdate()->findOrFail($reason->id);
            $reason->label = $label;
            $reason->requires_note = $requiresNote;
            $reason->save();

            return $reason;
        });
    }
}
