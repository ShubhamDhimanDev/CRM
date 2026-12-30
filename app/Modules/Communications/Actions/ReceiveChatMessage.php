<?php

namespace App\Modules\Communications\Actions;

use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Communications\Data\ReceivedChatMessage;
use App\Modules\Communications\Enums\ChatDirection;
use App\Modules\Communications\Enums\ChatMessageKind;
use App\Modules\Communications\Events\ChatMessageReceived;
use App\Modules\Communications\Jobs\FetchChatFile;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\ChatMessage;
use App\Modules\Contacts\Actions\FindOrCreateContact;
use App\Modules\Contacts\Data\ContactData;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Stores a message a customer sent in a messaging app (DES-0036 "Receiving").
 *
 * The first one makes the chat, for the contact with the phone number, else a
 * new contact. The app vouches for the number, so unlike in a form it is the
 * customer's own. A contact that was there already is not changed. The chat
 * is filed under the contact's only open deal; Leads makes a deal when there
 * is none (`ChatMessageReceived`).
 *
 * A message that is delivered twice is stored once. Messages to one account
 * are stored one at a time: two first messages a moment apart would otherwise
 * both make a contact.
 */
class ReceiveChatMessage
{
    private const int LOCK_SECONDS = 30;

    private const int LOCK_WAIT_SECONDS = 10;

    private const int NAME_MAX = 100;

    public function __construct(
        private readonly FindOrCreateContact $findOrCreateContact,
        private readonly TimelineTargetRegistry $targets,
        private readonly ChatTimeline $timeline,
    ) {}

    /**
     * @return ChatMessage|null Null for a notice about somebody without a chat
     */
    public function handle(ReceivedChatMessage $received): ?ChatMessage
    {
        return Cache::lock("communications:chats:{$received->channel}:{$received->accountId}", self::LOCK_SECONDS)->block(
            self::LOCK_WAIT_SECONDS,
            fn (): ?ChatMessage => DB::transaction(fn (): ?ChatMessage => $this->store($received)),
        );
    }

    private function store(ReceivedChatMessage $received): ?ChatMessage
    {
        $stored = ChatMessage::query()->where('provider_message_id', $received->id)->first();

        if ($stored !== null) {
            return $stored;
        }

        $chat = $this->chat($received);

        if ($chat === null) {
            return null;
        }

        $needsAnswer = $received->kind->needsAnswer();
        $startsUnread = $needsAnswer && $chat->unread_count === 0;

        $message = ChatMessage::query()->create([
            'chat_id' => $chat->id,
            'direction' => ChatDirection::Inbound,
            'kind' => $received->kind,
            'provider_message_id' => $received->id,
            'text' => $received->text,
            'file' => $received->file,
            'ad' => $received->ad === [] ? null : $received->ad,
            'occurred_at' => $received->sentAt,
        ]);

        $chat->fill([
            'profile_name' => $received->profileName === null ? $chat->profile_name : Str::limit($received->profileName, 255, ''),
            'last_message_at' => $chat->last_message_at->max($received->sentAt),
        ]);

        if ($needsAnswer) {
            $about = $this->aboutFor($chat);
            $chat->fill([
                'context_type' => $about?->getMorphClass(),
                'context_id' => $about?->getKey(),
                'unread_count' => $chat->unread_count + 1,
                'last_inbound_at' => $chat->last_inbound_at?->max($received->sentAt) ?? $received->sentAt,
                'done_at' => null,
            ]);
            $chat->setRelation('context', $about);
        }

        $chat->save();

        if ($needsAnswer) {
            $this->timeline->received($message, $chat);
            DB::afterCommit(fn () => ChatMessageReceived::dispatch($message->id, $chat->id, $chat->contact_id, $startsUnread));
        }

        if ($received->file !== null) {
            FetchChatFile::dispatch($message->id)->afterCommit();
        }

        return $message;
    }

    /**
     * The customer's chat, by the app's own id before the phone number; both
     * are kept, as later messages may name only one.
     */
    private function chat(ReceivedChatMessage $received): ?Chat
    {
        $chats = fn () => Chat::query()
            ->where('channel', $received->channel)
            ->where('account_id', $received->accountId)
            ->lockForUpdate();
        $known = $received->customerId === null ? null : $chats()->where('customer_id', $received->customerId)->first();
        $samePhone = $received->phone === null ? null : $chats()->where('phone', $received->phone)->first();
        $chat = $known ?? $samePhone;

        if ($chat === null) {
            return $received->kind === ChatMessageKind::Notice ? null : Chat::query()->create([
                'channel' => $received->channel,
                'account_id' => $received->accountId,
                'customer_id' => $received->customerId,
                'phone' => $received->phone,
                'contact_id' => $this->contact($received)->id,
                'last_message_at' => $received->sentAt,
            ]);
        }

        $chat->customer_id = $received->customerId ?? $chat->customer_id;

        if ($samePhone === null || $samePhone->is($chat)) {
            $chat->phone = $received->phone ?? $chat->phone;
        }

        // A new number or id of the customer, unless another chat has it.
        if ($received->newCustomerId !== null && $chats()->where('customer_id', $received->newCustomerId)->doesntExist()) {
            $chat->customer_id = $received->newCustomerId;
        }

        if ($received->newPhone !== null && $chats()->where('phone', $received->newPhone)->doesntExist()) {
            $chat->phone = $received->newPhone;
        }

        return $chat;
    }

    private function contact(ReceivedChatMessage $received): Contact
    {
        [$first, $last] = $this->names($received->profileName);

        if ($first === '' && $received->phone === null) {
            $first = __('Unknown customer');
        }

        return $this->findOrCreateContact->handle(null, new ContactData(firstName: $first, lastName: $last, phone: $received->phone), fillsGaps: false);
    }

    /**
     * A profile name is any text. Emails greet people by their name, so one
     * with a web address is not taken over, and a dot inside it gets a space.
     *
     * @return array{string, string|null}
     */
    private function names(?string $profileName): array
    {
        $name = Str::squish((string) preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', (string) $profileName));

        if ($name === '' || preg_match('~://|\bwww\.~iu', $name) === 1) {
            return ['', null];
        }

        $name = (string) preg_replace('/\.(?=[^\s.])/u', '. ', $name);
        $parts = explode(' ', $name, 2);

        return [mb_substr($parts[0], 0, self::NAME_MAX), isset($parts[1]) ? mb_substr($parts[1], 0, self::NAME_MAX) : null];
    }

    /**
     * What it is about already while that is open, else the only open record
     * of the contact, else what it was about.
     */
    private function aboutFor(Chat $chat): ?Model
    {
        $open = $this->targets->openRecordsOf([$chat->contact_id]);
        $isOpen = array_any($open, fn (Model $record): bool => $record->getMorphClass() === $chat->context_type && $record->getKey() === $chat->context_id);

        return ! $isOpen && count($open) === 1 ? $open[0] : $chat->context;
    }
}
