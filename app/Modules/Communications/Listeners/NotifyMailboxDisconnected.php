<?php

namespace App\Modules\Communications\Listeners;

use App\Modules\Communications\Events\MailboxDisconnected;
use App\Modules\Communications\Models\Mailbox;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Tells a user that their mailbox is no longer connected, unless they
 * disconnected it themself (DES-0012 "Disconnecting"): notification type
 * `communications.mailbox_disconnected`.
 */
class NotifyMailboxDisconnected implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    /**
     * The notification type Communications registers.
     */
    public const string TYPE = 'communications.mailbox_disconnected';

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

    public function shouldQueue(MailboxDisconnected $event): bool
    {
        return $event->actorId !== $event->userId;
    }

    public function handle(MailboxDisconnected $event): void
    {
        $mailbox = Mailbox::query()->with('user')->find($event->mailboxId);

        if ($mailbox === null || $mailbox->isActive()) {
            return;
        }

        $this->notifyUsers->handle(
            self::TYPE,
            [$mailbox->user],
            new NotificationData(
                title: __('Your mailbox is disconnected'),
                body: __('The CRM no longer reads or sends emails with :address. Connect it again to go on.', ['address' => $mailbox->address]),
                url: route('communications.mailbox.show', absolute: false),
            ),
            "mailbox:{$mailbox->id}:{$mailbox->updated_at?->getTimestamp()}",
        );
    }
}
