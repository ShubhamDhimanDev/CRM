<?php

namespace App\Modules\Communications\Listeners;

use App\Models\User;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Communications\Events\ChatMessageReceived;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\ChatMessage;
use App\Modules\Communications\Queries\ChatProviders;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Platform\Enums\VisibilityScope;
use App\Modules\Platform\Queries\PermissionHolders;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Tells whoever has the deal or the contact that a customer wrote, and when
 * nobody has them, those who see every contact (DES-0036): notification type
 * `communications.chat_message`. Once until the chat is read, and without
 * what the customer wrote.
 *
 * It waits a moment, so that a message that brings in a lead goes to the
 * person the lead was given to. They are told about the lead already, so not
 * about the message too.
 */
class NotifyChatMessage implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    /**
     * The notification type Communications registers.
     */
    public const string TYPE = 'communications.chat_message';

    public int $tries = 3;

    public int $delay = 20;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 60];

    public function __construct(
        private readonly NotifyUsers $notifyUsers,
        private readonly TimelineTargetRegistry $targets,
        private readonly PermissionHolders $permissionHolders,
        private readonly ChatProviders $providers,
    ) {}

    public function viaQueue(): string
    {
        return QueueName::Notifications->value;
    }

    public function shouldQueue(ChatMessageReceived $event): bool
    {
        return $event->startsUnread;
    }

    public function handle(ChatMessageReceived $event): void
    {
        $chat = Chat::query()->with(['contact.owner', 'context'])->find($event->chatId);
        $message = ChatMessage::query()->find($event->messageId);

        if ($chat === null || $message?->created_at === null || $chat->unread_count === 0) {
            return;
        }

        $owner = $this->ownerOf($chat);
        $isNewLead = $chat->lead_captured_at?->gte($message->created_at) === true;

        if ($owner !== null && $isNewLead) {
            return;
        }

        $this->notifyUsers->handle(
            self::TYPE,
            $owner === null
                ? $this->permissionHolders->activeUsersWith(Contact::VIEW_PERMISSION, VisibilityScope::All)->filter(fn (User $user): bool => $user->can(Chat::PERMISSION))
                : [$owner],
            new NotificationData(
                title: __('New :app message: :contact', ['app' => $this->providers->label($chat->channel), 'contact' => $chat->contact->display_name]),
                body: __('Open the chat to read and answer it.'),
                url: route('communications.chats.show', $chat, absolute: false),
                subject: $chat->contact,
            ),
            "chat-message:{$message->id}",
        );
    }

    /**
     * Who has the deal, else the contact, while they can use the chats.
     */
    private function ownerOf(Chat $chat): ?User
    {
        $ownerId = $chat->context === null ? null : $this->targets->forRecord($chat->context)?->ownerIdOf($chat->context);
        $owner = ($ownerId === null ? null : User::query()->find($ownerId)) ?? $chat->contact->owner;

        return $owner !== null && $owner->deactivated_at === null && $owner->can(Chat::PERMISSION) ? $owner : null;
    }
}
