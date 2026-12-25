<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Pipelines\Models\Deal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves an open deal to another active pipeline, into the given open stage
 * or its first one (DES-0007 "Deal lifecycle"). Choosing the pipeline it is
 * in without a stage changes nothing. The caller authorises
 * `pipelines.deal.update`.
 */
class MoveDealToPipeline
{
    public function __construct(
        private readonly DealMoves $moves,
        private readonly DealPlacement $placement,
    ) {}

    /**
     * @throws ValidationException keyed `deal`, `pipeline_id`, `stage_id`, `value` or `custom_fields.<key>`
     */
    public function handle(?User $actor, Deal $deal, int $pipelineId, ?int $stageId = null): Deal
    {
        return DB::transaction(function () use ($actor, $deal, $pipelineId, $stageId): Deal {
            $deal = $this->moves->lockedOpenDeal($deal);
            $pipeline = $this->placement->pipeline($pipelineId);

            if ($pipeline->id === $deal->pipeline_id && $stageId === null) {
                return $deal;
            }

            $stage = $this->placement->openStage($pipeline->id, $stageId);

            if ($stage->id === $deal->stage_id) {
                return $deal;
            }

            $this->moves->ensureRequiredFields($deal, $stage);

            return $this->moves->enter($deal, $stage, $actor);
        });
    }
}
