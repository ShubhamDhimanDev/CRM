<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Pipelines\Models\Deal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves an open deal to another open stage of its pipeline (DES-0007 "Deal
 * lifecycle"). Won and lost stages are refused: deals enter them only
 * through `MarkDealWon` and `MarkDealLost`. Moving to the stage it is in
 * changes nothing. The caller authorises `pipelines.deal.update`.
 */
class MoveDealToStage
{
    public function __construct(
        private readonly DealMoves $moves,
        private readonly DealPlacement $placement,
    ) {}

    /**
     * @throws ValidationException keyed `deal`, `stage_id`, `value` or `custom_fields.<key>`
     */
    public function handle(?User $actor, Deal $deal, int $stageId): Deal
    {
        return DB::transaction(function () use ($actor, $deal, $stageId): Deal {
            $deal = $this->moves->lockedOpenDeal($deal);
            $stage = $this->placement->openStage($deal->pipeline_id, $stageId);

            if ($stage->id === $deal->stage_id) {
                return $deal;
            }

            $this->moves->ensureRequiredFields($deal, $stage);

            return $this->moves->enter($deal, $stage, $actor);
        });
    }
}
