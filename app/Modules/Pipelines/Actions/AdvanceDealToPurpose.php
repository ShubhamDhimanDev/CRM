<?php

namespace App\Modules\Pipelines\Actions;

use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Enums\StageType;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\PipelineStage;
use Illuminate\Support\Facades\DB;

/**
 * Moves a deal on when something happened elsewhere (DES-0007 "Deal
 * lifecycle"): Quotes sends a quote, Scheduling books a job. Only an open
 * deal moves, only forward, and only when its pipeline has an active stage
 * with the purpose. The system is the actor. The stage's required fields
 * are not checked: the event already happened, and a missing field must not
 * stop the quote or booking that caused it.
 */
class AdvanceDealToPurpose
{
    public function __construct(private readonly DealMoves $moves) {}

    /**
     * @return bool Whether the deal moved
     */
    public function handle(Deal $deal, string $purpose): bool
    {
        return DB::transaction(function () use ($deal, $purpose): bool {
            $deal = $this->moves->locked($deal);

            if ($deal->status !== DealStatus::Open) {
                return false;
            }

            $stage = PipelineStage::query()
                ->where('pipeline_id', $deal->pipeline_id)
                ->where('purpose', $purpose)
                ->where('type', StageType::Open)
                ->whereNull('archived_at')
                ->sharedLock()
                ->first();
            $current = PipelineStage::query()->findOrFail($deal->stage_id);

            if ($stage === null || $stage->position <= $current->position) {
                return false;
            }

            $this->moves->enter($deal, $stage, null);

            return true;
        });
    }
}
