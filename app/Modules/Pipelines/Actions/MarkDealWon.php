<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Activities\Actions\CloseOpenTasksFor;
use App\Modules\Pipelines\Enums\StageType;
use App\Modules\Pipelines\Events\DealWon;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\Currency;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Closes an open deal as won (DES-0007 "Deal lifecycle", #34): the final
 * value, which may be 0, and the won stage's required fields must be given.
 * The deal moves to its pipeline's won stage and its open tasks are
 * cancelled. Recorded as `pipelines.deal.won`; `DealWon` follows after
 * commit. Won is final (K15). The caller authorises `pipelines.deal.update`.
 */
class MarkDealWon
{
    public function __construct(
        private readonly DealMoves $moves,
        private readonly DealPlacement $placement,
        private readonly DealRules $rules,
        private readonly DealTimeline $timeline,
        private readonly CloseOpenTasksFor $closeOpenTasksFor,
        private readonly RecordAudit $recordAudit,
        private readonly MoneyFormatter $moneyFormatter,
    ) {}

    /**
     * @throws ValidationException keyed `deal`, `value` or `custom_fields.<key>`
     */
    public function handle(?User $actor, Deal $deal, string $value): Deal
    {
        $money = $this->rules->value($value);

        if ($money === null) {
            throw ValidationException::withMessages(['value' => __('Enter the final value; 0 is allowed.')]);
        }

        $money = $money->rounded(Currency::install());

        return DB::transaction(function () use ($actor, $deal, $money): Deal {
            $deal = $this->moves->lockedOpenDeal($deal);
            $stage = $this->placement->closedStage($deal->pipeline_id, StageType::Won);
            $now = now()->toImmutable();

            if ($deal->value === null || ! $deal->value->equals($money)) {
                $deal->value = $money;
            }

            $this->moves->ensureRequiredFields($deal, $stage);

            $deal->won_at = $now;
            $deal->closed_at = $now;
            $this->moves->place($deal, $stage, $actor);
            $this->closeOpenTasksFor->handle($deal, 'deal_won');
            $this->timeline->won($deal, $this->moneyFormatter->format($money), $actor);

            $this->recordAudit->handle(new AuditEntry(
                event: 'pipelines.deal.won',
                subject: $deal,
                after: ['value' => $money->storageValue(), 'won_at' => $now],
                actorId: $actor?->id,
            ));

            DB::afterCommit(fn () => DealWon::dispatch($deal->id, $actor?->id));

            return $deal;
        });
    }
}
