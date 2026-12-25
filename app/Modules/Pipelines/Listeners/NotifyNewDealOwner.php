<?php

namespace App\Modules\Pipelines\Listeners;

use App\Models\User;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Pipelines\Events\DealOwnerChanged;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Tells the new owner of a deal that somebody else gave it to them (DES-0008
 * "Staff notifications"): notification type `pipelines.deal_assigned`.
 *
 * Nothing is sent when the CRM chose the owner: the assignment rules do that
 * for a new lead, and Leads tells its owner about the lead.
 */
class NotifyNewDealOwner implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    /**
     * The notification type Pipelines registers.
     */
    public const string TYPE = 'pipelines.deal_assigned';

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

    /**
     * The event also tells of a new team with the same owner.
     */
    public function shouldQueue(DealOwnerChanged $event): bool
    {
        return $event->changedBy !== null
            && $event->toOwnerId !== null
            && $event->toOwnerId !== $event->fromOwnerId
            && $event->toOwnerId !== $event->changedBy;
    }

    public function handle(DealOwnerChanged $event): void
    {
        $deal = Deal::query()->with(['contact', 'owner'])->find($event->dealId);
        $giver = User::query()->find($event->changedBy);

        // Someone may have given it to yet another user meanwhile.
        if ($deal === null || $giver === null || $deal->owner === null || $deal->owner_id !== $event->toOwnerId) {
            return;
        }

        $this->notifyUsers->handle(
            self::TYPE,
            [$deal->owner],
            new NotificationData(
                title: __('Now yours: :deal', ['deal' => $deal->title]),
                body: __(':name gave it to you. Contact: :contact.', ['name' => $giver->name, 'contact' => $deal->contact->display_name]),
                url: route('deals.show', $deal, absolute: false),
                subject: $deal,
            ),
            $this->idempotencyKey(),
        );
    }

    /**
     * The same for a retry of this job, but not when the user gets the deal
     * a second time.
     */
    private function idempotencyKey(): ?string
    {
        $uuid = $this->job?->uuid();

        return $uuid === null ? null : "job:{$uuid}";
    }
}
