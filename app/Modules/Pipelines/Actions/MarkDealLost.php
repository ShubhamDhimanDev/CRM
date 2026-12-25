<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Activities\Actions\CloseOpenTasksFor;
use App\Modules\Pipelines\Enums\StageType;
use App\Modules\Pipelines\Events\DealLost;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\LostReason;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Closes an open deal as lost (DES-0007 "Deal lifecycle", #35) for an
 * active lost reason, with a note when the reason requires one and the
 * fields the lost stage requires, if any. The deal moves to its pipeline's
 * lost stage and its open tasks are cancelled. Recorded as
 * `pipelines.deal.lost`; `DealLost` follows after commit. The caller
 * authorises `pipelines.deal.update`.
 *
 * @see ReopenDeal
 */
class MarkDealLost
{
    public const int NOTE_MAX = 1000;

    public function __construct(
        private readonly DealMoves $moves,
        private readonly DealPlacement $placement,
        private readonly DealTimeline $timeline,
        private readonly CloseOpenTasksFor $closeOpenTasksFor,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @throws ValidationException keyed `deal`, `lost_reason_id`, `lost_note`, `value` or `custom_fields.<key>`
     */
    public function handle(?User $actor, Deal $deal, int $lostReasonId, ?string $note = null): Deal
    {
        $note = trim((string) $note);

        if (mb_strlen($note) > self::NOTE_MAX) {
            throw ValidationException::withMessages(['lost_note' => __('Enter a note of at most :max characters.', ['max' => self::NOTE_MAX])]);
        }

        return DB::transaction(function () use ($actor, $deal, $lostReasonId, $note): Deal {
            $deal = $this->moves->lockedOpenDeal($deal);
            $reason = LostReason::query()->whereNull('archived_at')->sharedLock()->find($lostReasonId);

            if ($reason === null) {
                throw ValidationException::withMessages(['lost_reason_id' => __('Choose a reason from the list.')]);
            }

            if ($reason->requires_note && $note === '') {
                throw ValidationException::withMessages(['lost_note' => __('Enter a note for ":reason".', ['reason' => $reason->label])]);
            }

            $stage = $this->placement->closedStage($deal->pipeline_id, StageType::Lost);
            $this->moves->ensureRequiredFields($deal, $stage);
            $now = now()->toImmutable();

            $deal->lost_reason_id = $reason->id;
            $deal->lost_note = $note === '' ? null : $note;
            $deal->lost_at = $now;
            $deal->closed_at = $now;
            $this->moves->place($deal, $stage, $actor);
            $this->closeOpenTasksFor->handle($deal, 'deal_lost');
            $this->timeline->lost($deal, $reason, $actor);

            $this->recordAudit->handle(new AuditEntry(
                event: 'pipelines.deal.lost',
                subject: $deal,
                after: ['lost_reason' => $reason->label, 'lost_note' => $deal->lost_note, 'lost_at' => $now],
                actorId: $actor?->id,
            ));

            DB::afterCommit(fn () => DealLost::dispatch($deal->id, $reason->id, $actor?->id));

            return $deal;
        });
    }
}
