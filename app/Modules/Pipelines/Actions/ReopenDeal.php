<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Contacts\Actions\EnsureContactNotErased;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Events\DealReopened;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\LostReason;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reopens a lost deal into an open stage of its pipeline (DES-0007 "Deal
 * lifecycle", #37, K15). The deal's lost reason, note and times are
 * cleared; its timeline and the audit log keep them. The stage's required
 * fields are not asked for, and tasks cancelled when the deal was lost stay
 * cancelled. A won deal cannot be reopened, nor a deal of an archived
 * pipeline. Recorded as `pipelines.deal.reopened`; `DealReopened` follows
 * after commit. The caller authorises `pipelines.deal.reopen` on the deal.
 */
class ReopenDeal
{
    public function __construct(
        private readonly DealMoves $moves,
        private readonly DealPlacement $placement,
        private readonly DealTimeline $timeline,
        private readonly RecordAudit $recordAudit,
        private readonly EnsureContactNotErased $ensureNotErased,
    ) {}

    /**
     * @throws ValidationException keyed `deal` or `stage_id`
     */
    public function handle(?User $actor, Deal $deal, int $stageId): Deal
    {
        return DB::transaction(function () use ($actor, $deal, $stageId): Deal {
            $deal = $this->moves->locked($deal);

            if ($deal->status !== DealStatus::Lost) {
                throw ValidationException::withMessages(['deal' => $deal->status === DealStatus::Won
                    ? __('A won deal cannot be reopened.')
                    : __(':deal is already open.', ['deal' => $deal->title])]);
            }

            $this->ensureNotErased->handle($deal->contact_id, 'deal');

            // Locked, so the pipeline cannot be archived while the deal reopens in it.
            if (Pipeline::query()->sharedLock()->findOrFail($deal->pipeline_id)->isArchived()) {
                throw ValidationException::withMessages(['deal' => __('The pipeline of this deal is archived. An admin must restore it first.')]);
            }

            $stage = $this->placement->openStage($deal->pipeline_id, $stageId);
            $reason = $deal->lost_reason_id === null ? null : LostReason::query()->find($deal->lost_reason_id);
            $before = ['lost_reason' => $reason?->label, 'lost_note' => $deal->lost_note, 'lost_at' => $deal->lost_at];

            $deal->lost_reason_id = null;
            $deal->lost_note = null;
            $deal->lost_at = null;
            $deal->closed_at = null;
            $this->moves->place($deal, $stage, $actor);
            $this->timeline->reopened($deal, $stage, $actor);

            $this->recordAudit->handle(new AuditEntry(
                event: 'pipelines.deal.reopened',
                subject: $deal,
                before: $before,
                after: ['stage' => $stage->name],
                actorId: $actor?->id,
            ));

            DB::afterCommit(fn () => DealReopened::dispatch($deal->id, $stage->id, $actor?->id));

            return $deal;
        });
    }
}
