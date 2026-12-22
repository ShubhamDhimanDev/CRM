<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Brings an archived open stage back (K13). Refused when another active
 * stage of the pipeline has taken its purpose meanwhile. Audited through
 * `RecordsAudit`. The caller authorises `pipelines.pipeline.update`.
 */
class UnarchiveStage
{
    /**
     * @throws ValidationException keyed `stage`
     */
    public function handle(?User $actor, PipelineStage $stage): PipelineStage
    {
        return DB::transaction(function () use ($stage): PipelineStage {
            Pipeline::query()->lockForUpdate()->findOrFail($stage->pipeline_id);
            $stage = PipelineStage::query()->findOrFail($stage->id);

            if ($stage->archived_at === null) {
                return $stage;
            }

            $purposeTaken = $stage->purpose !== null && PipelineStage::query()
                ->where('pipeline_id', $stage->pipeline_id)
                ->where('purpose', $stage->purpose)
                ->whereNull('archived_at')
                ->exists();

            if ($purposeTaken) {
                throw ValidationException::withMessages(['stage' => __('Another stage of this pipeline has this stage\'s purpose now.')]);
            }

            $stage->archived_at = null;
            $stage->save();

            return $stage;
        });
    }
}
