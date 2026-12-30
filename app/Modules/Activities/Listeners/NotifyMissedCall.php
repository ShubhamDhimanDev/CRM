<?php

namespace App\Modules\Activities\Listeners;

use App\Models\User;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Activities\Events\CustomerCallMissed;
use App\Modules\Activities\Models\PhoneCall;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

/**
 * Tells the owner of the open deal that their customer called in vain
 * (DES-0034, #13). A caller without one becomes a lead instead.
 */
class NotifyMissedCall implements ShouldQueueAfterCommit
{
    /**
     * The notification type Activities registers.
     */
    public const string TYPE = 'activities.missed_call';

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 60];

    public function __construct(
        private readonly NotifyUsers $notifyUsers,
        private readonly TimelineTargetRegistry $targets,
    ) {}

    public function viaQueue(): string
    {
        return QueueName::Notifications->value;
    }

    public function handle(CustomerCallMissed $event): void
    {
        $call = PhoneCall::query()->find($event->phoneCallId);
        $record = $call?->context;
        $target = $record === null ? null : $this->targets->forRecord($record);
        $owner = $record === null || $target === null ? null : User::query()->find($target->ownerIdOf($record));

        if ($call === null || $record === null || $target === null || $owner === null) {
            return;
        }

        $this->notifyUsers->handle(
            self::TYPE,
            [$owner],
            new NotificationData(
                title: __('Missed call: :customer', ['customer' => $call->contact->display_name ?? $call->phone]),
                body: __('They called from :phone about :record and nobody answered.', ['phone' => $call->phone, 'record' => $target->titleOf($record) ?? __('an open deal')]),
                url: $target->urlOf($record),
                subject: $record,
            ),
            "call:{$call->id}",
        );
    }
}
