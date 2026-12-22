<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Archives a pipeline (K13: never deleted). Refused for the default
 * pipeline and while it holds open deals; its won and lost deals stay
 * where they are. Audited through `RecordsAudit`. The caller authorises
 * `pipelines.pipeline.update`.
 *
 * @see UnarchivePipeline
 */
class ArchivePipeline
{
    /**
     * @throws ValidationException keyed `pipeline`
     */
    public function handle(?User $actor, Pipeline $pipeline): Pipeline
    {
        return DB::transaction(function () use ($pipeline): Pipeline {
            $pipeline = Pipeline::query()->lockForUpdate()->findOrFail($pipeline->id);

            if ($pipeline->isArchived()) {
                return $pipeline;
            }

            if ($pipeline->is_default) {
                throw ValidationException::withMessages(['pipeline' => __('Make another pipeline the default before archiving this one.')]);
            }

            $openDeals = Deal::query()->where('pipeline_id', $pipeline->id)->where('status', DealStatus::Open)->count();

            if ($openDeals > 0) {
                throw ValidationException::withMessages(['pipeline' => trans_choice('This pipeline still has :count open deal. Move or close it first.|This pipeline still has :count open deals. Move or close them first.', $openDeals, ['count' => $openDeals])]);
            }

            $pipeline->archived_at = now();
            $pipeline->save();

            return $pipeline;
        });
    }
}
