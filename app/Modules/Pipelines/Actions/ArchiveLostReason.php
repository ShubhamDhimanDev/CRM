<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Pipelines\Models\LostReason;
use Illuminate\Support\Facades\DB;

/**
 * Archives a lost reason (K13: never deleted): it is no longer offered, and
 * deals lost for it keep it. Audited through `RecordsAudit`. The caller
 * authorises `pipelines.pipeline.update`.
 *
 * @see UnarchiveLostReason
 */
class ArchiveLostReason
{
    public function handle(?User $actor, LostReason $reason): LostReason
    {
        return DB::transaction(function () use ($reason): LostReason {
            $reason = LostReason::query()->lockForUpdate()->findOrFail($reason->id);

            if (! $reason->isArchived()) {
                $reason->archived_at = now();
                $reason->save();
            }

            return $reason;
        });
    }
}
