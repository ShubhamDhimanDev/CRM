<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Pipelines\Enums\StageType;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Archives a stage (K13: never deleted). Refused for the won and lost
 * stages, for a pipeline's last active open stage and while any deal is in
 * the stage (#22). Audited through `RecordsAudit`. The caller authorises
 * `pipelines.pipeline.update`.
 */
class ArchiveStage
{
    /**
     * @throws ValidationException keyed `stage`
     */
    public function handle(?User $actor, PipelineStage $stage): PipelineStage
    {
        return DB::transaction(function () use ($stage): PipelineStage {
            Pipeline::query()->lockForUpdate()->findOrFail($stage->pipeline_id);
            $stage = PipelineStage::query()->findOrFail($stage->id);

            if ($stage->archived_at !== null) {
                return $stage;
            }

            if ($stage->type !== StageType::Open) {
                throw ValidationException::withMessages(['stage' => __('The won and lost stages cannot be archived.')]);
            }

            $otherOpen = PipelineStage::query()
                ->where('pipeline_id', $stage->pipeline_id)
                ->where('type', StageType::Open)
                ->whereNull('archived_at')
                ->whereKeyNot($stage->id)
                ->exists();

            if (! $otherOpen) {
                throw ValidationException::withMessages(['stage' => __('A pipeline needs at least one open stage.')]);
            }

            $deals = Deal::query()->where('stage_id', $stage->id)->count();

            if ($deals > 0) {
                throw ValidationException::withMessages(['stage' => trans_choice(':count deal is still in this stage. Move it first.|:count deals are still in this stage. Move them first.', $deals, ['count' => $deals])]);
            }

            $stage->archived_at = now();
            $stage->save();

            return $stage;
        });
    }
}
