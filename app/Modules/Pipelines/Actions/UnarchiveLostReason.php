<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Pipelines\Models\LostReason;
use Illuminate\Support\Facades\DB;

/**
 * Offers an archived lost reason again (K13). Audited through
 * `RecordsAudit`. The caller authorises `pipelines.pipeline.update`.
 */
class UnarchiveLostReason
{
    public function handle(?User $actor, LostReason $reason): LostReason
    {
        return DB::transaction(function () use ($reason): LostReason {
            $reason = LostReason::query()->lockForUpdate()->findOrFail($reason->id);

            if ($reason->isArchived()) {
                $reason->archived_at = null;
                $reason->save();
            }

            return $reason;
        });
    }
}
