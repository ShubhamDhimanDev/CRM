<?php

namespace App\Modules\Leads\Listeners;

use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\Events\LeadCaptured;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Tells the owner of a new deal about the lead (DES-0008 "Staff
 * notifications", #24): notification type `leads.new_lead_assigned`.
 *
 * Nothing is sent for a lead added to an open deal, for a deal without an
 * owner, or to somebody who entered the lead for themselves. An import sends
 * nothing either: a file has up to 50,000 rows.
 *
 * Queued on `notifications`, which the worker empties before `default`, so
 * the alert does not wait behind other leads that still have to be processed.
 */
class NotifyNewLeadOwner implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    /**
     * The notification type Leads registers.
     */
    public const string TYPE = 'leads.new_lead_assigned';

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 60];

    public function __construct(private readonly NotifyUsers $notifyUsers) {}

    public function viaQueue(): string
    {
        return QueueName::Notifications->value;
    }

    public function shouldQueue(LeadCaptured $event): bool
    {
        return $event->isNewDeal && ! $event->isImported;
    }

    public function handle(LeadCaptured $event): void
    {
        $deal = Deal::query()->with(['contact', 'owner'])->find($event->dealId);
        $submission = LeadSubmission::query()->with('source')->find($event->submissionId);

        if ($deal === null || $submission === null || $submission->source->type === SourceType::Import) {
            return;
        }

        if ($deal->owner === null || $deal->owner_id === $deal->created_by) {
            return;
        }

        $this->notifyUsers->handle(
            self::TYPE,
            [$deal->owner],
            new NotificationData(
                title: __('New lead: :contact', ['contact' => $deal->contact->display_name]),
                body: $submission->is_incomplete
                    ? __('Source: :source. The customer did not finish the form.', ['source' => $submission->source->name])
                    : __('Source: :source', ['source' => $submission->source->name]),
                url: route('deals.show', $deal, absolute: false),
                subject: $deal,
            ),
            "deal:{$deal->id}",
        );
    }
}
