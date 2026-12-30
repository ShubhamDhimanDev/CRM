<?php

namespace App\Modules\Leads\Listeners;

use App\Modules\Leads\Actions\PlanAdConversion;
use App\Modules\Leads\Data\Settings\ConversionSettings;
use App\Modules\Leads\Enums\AdConversionEvent;
use App\Modules\Leads\Events\LeadCaptured;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Pipelines\Events\DealStageChanged;
use App\Modules\Pipelines\Events\DealWon;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Enums\QueueName;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

/**
 * What of a deal's life an ad platform hears about (DES-0036, #10): it came in
 * as a lead, it reached a stage that counts as qualified, and it was won. Off
 * unless an administrator switched it on; then nothing is even queued.
 */
class ReportAdConversions implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [30, 300];

    public function __construct(
        private readonly Settings $settings,
        private readonly PlanAdConversion $planAdConversion,
    ) {}

    public function viaQueue(): string
    {
        return QueueName::Default->value;
    }

    public function shouldQueue(LeadCaptured|DealStageChanged|DealWon $event): bool
    {
        $settings = $this->settings->get(ConversionSettings::class);

        return $settings->enabled && match (true) {
            $event instanceof DealStageChanged => in_array($event->toStageId, $settings->qualified_stage_ids, true),
            $event instanceof LeadCaptured => ! $event->isImported,
            default => true,
        };
    }

    public function handle(LeadCaptured|DealStageChanged|DealWon $event): void
    {
        $deal = Deal::query()->with('contact')->find($event->dealId);

        if ($deal === null) {
            return;
        }

        if ($event instanceof DealWon) {
            $this->planAdConversion->handle($deal, AdConversionEvent::Purchase, $deal->won_at ?? CarbonImmutable::now());
        } elseif ($event instanceof DealStageChanged) {
            $isThere = $deal->stage_id === $event->toStageId;
            $this->planAdConversion->handle($deal, AdConversionEvent::Qualified, $isThere ? $deal->stage_entered_at : CarbonImmutable::now());
        } else {
            $this->leadCaptured($deal, $event);
        }
    }

    /**
     * Only the enquiry that made the lead counts, or for a form that was not
     * finished at first, the one that finished it.
     */
    private function leadCaptured(Deal $deal, LeadCaptured $event): void
    {
        $first = LeadSubmission::query()->where('deal_id', $deal->id)->where('is_incomplete', false)->orderBy('id')->first();

        if ($first !== null && $first->id === $event->submissionId) {
            $this->planAdConversion->handle($deal, AdConversionEvent::Lead, $first->received_at);
        }
    }
}
