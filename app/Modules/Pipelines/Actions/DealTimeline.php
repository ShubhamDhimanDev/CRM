<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Activities\Actions\RecordTimelineEntry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Activities\Models\Activity;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\LostReason;
use App\Modules\Pipelines\Models\PipelineStage;

/**
 * The system entries Pipelines writes on a deal's timeline (DES-0007
 * "Timeline and tasks"). Call them inside the transaction that makes the
 * change. System entries cannot be deleted (K17).
 */
class DealTimeline
{
    public const string STAGE_CHANGED = 'pipelines.stage_changed';

    public const string OWNER_CHANGED = 'pipelines.owner_changed';

    public const string WON = 'pipelines.won';

    public const string LOST = 'pipelines.lost';

    public const string REOPENED = 'pipelines.reopened';

    public function __construct(private readonly RecordTimelineEntry $recordTimelineEntry) {}

    public function ownerChanged(Deal $deal, ?User $from, ?User $to, ?User $actor): Activity
    {
        $summary = match (true) {
            $to === null => __('Unassigned from :from', ['from' => $from->name ?? __('nobody')]),
            $from === null => __('Assigned to :to', ['to' => $to->name]),
            default => __('Reassigned from :from to :to', ['from' => $from->name, 'to' => $to->name]),
        };

        return $this->record($deal, self::OWNER_CHANGED, $summary, $actor, [
            'from_owner_id' => $from?->id,
            'from_owner' => $from?->name,
            'to_owner_id' => $to?->id,
            'to_owner' => $to?->name,
        ]);
    }

    /**
     * Names the pipeline too when the deal changed pipeline.
     */
    public function stageChanged(Deal $deal, PipelineStage $from, PipelineStage $to, ?User $actor): Activity
    {
        $summary = $from->pipeline_id === $to->pipeline_id
            ? __('Moved from :from to :to', ['from' => $from->name, 'to' => $to->name])
            : __('Moved to :pipeline: :to', ['pipeline' => $to->pipeline->name, 'to' => $to->name]);

        return $this->record($deal, self::STAGE_CHANGED, $summary, $actor, [
            'from_stage_id' => $from->id,
            'from_stage' => $from->name,
            'to_stage_id' => $to->id,
            'to_stage' => $to->name,
        ]);
    }

    /**
     * @param  string  $value  The final value as people read it, with its currency
     */
    public function won(Deal $deal, string $value, ?User $actor): Activity
    {
        return $this->record($deal, self::WON, __('Won for :value', ['value' => $value]), $actor, [
            'value' => $deal->value?->storageValue(),
        ]);
    }

    /**
     * Keeps the reason's wording and the note, so they stay readable after
     * the reason is renamed or the deal is reopened (K15).
     */
    public function lost(Deal $deal, LostReason $reason, ?User $actor): Activity
    {
        return $this->record($deal, self::LOST, __('Lost: :reason', ['reason' => $reason->label]), $actor, [
            'lost_reason_id' => $reason->id,
            'lost_reason' => $reason->label,
        ], $deal->lost_note);
    }

    public function reopened(Deal $deal, PipelineStage $stage, ?User $actor): Activity
    {
        return $this->record($deal, self::REOPENED, __('Reopened in :stage', ['stage' => $stage->name]), $actor, [
            'to_stage_id' => $stage->id,
            'to_stage' => $stage->name,
        ]);
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function record(Deal $deal, string $type, string $summary, ?User $actor, array $properties, ?string $body = null): Activity
    {
        return $this->recordTimelineEntry->handle(new TimelineEntry(
            type: $type,
            subject: $deal,
            summary: $summary,
            context: $deal,
            contactId: $deal->contact_id,
            actor: $actor,
            body: $body,
            properties: $properties,
        ));
    }
}
