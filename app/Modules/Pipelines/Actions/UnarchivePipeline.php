<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Pipelines\Models\Pipeline;

/**
 * Brings an archived pipeline back (K13); it goes back to its place in
 * the order. Audited through `RecordsAudit`. The caller authorises
 * `pipelines.pipeline.update`.
 */
class UnarchivePipeline
{
    public function handle(?User $actor, Pipeline $pipeline): Pipeline
    {
        if ($pipeline->isArchived()) {
            $pipeline->archived_at = null;
            $pipeline->save();
        }

        return $pipeline;
    }
}
