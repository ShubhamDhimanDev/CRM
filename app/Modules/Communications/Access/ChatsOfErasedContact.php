<?php

namespace App\Modules\Communications\Access;

use App\Modules\Communications\Enums\ChatMessageStatus;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\ChatMessage;
use App\Modules\Contacts\Contracts\ContactErasureParticipant;
use App\Modules\Contacts\Data\ErasedRecords;
use App\Modules\Contacts\Data\RecordLink;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Actions\DeleteDocuments;
use App\Modules\Platform\Data\RecordIds;

/**
 * Deletes the chats of an erased contact with their files (DES-0013,
 * DES-0036). What the app itself keeps is not touched.
 */
class ChatsOfErasedContact implements ContactErasureParticipant
{
    public function __construct(private readonly DeleteDocuments $deleteDocuments) {}

    public function label(): string
    {
        return __('Chats');
    }

    public function count(Contact $contact): int
    {
        return Chat::query()->where('contact_id', $contact->id)->count();
    }

    public function refusals(Contact $contact): array
    {
        $isSending = ChatMessage::query()
            ->whereIn('chat_id', Chat::query()->select('id')->where('contact_id', $contact->id))
            ->where('status', ChatMessageStatus::Queued)
            ->exists();

        return $isSending ? [new RecordLink(__('A chat message to this contact is being sent. Try again in a few minutes.'))] : [];
    }

    public function kept(Contact $contact): array
    {
        return [];
    }

    public function erase(Contact $contact): ErasedRecords
    {
        $deleted = new RecordIds;
        $files = [];

        foreach (Chat::query()->where('contact_id', $contact->id)->lockForUpdate()->get(['id']) as $chat) {
            foreach (ChatMessage::query()->where('chat_id', $chat->id)->select(['id', 'file'])->lazyById(RecordIds::CHUNK) as $message) {
                $deleted->add(ChatMessage::ALIAS, [$message->id]);

                if (isset($message->file['path'])) {
                    $files[] = $message->file['path'];
                }
            }

            ChatMessage::query()->where('chat_id', $chat->id)->delete();
            $chat->delete();
            $deleted->add(Chat::ALIAS, [$chat->id]);
        }

        $this->deleteDocuments->handle($files);

        return new ErasedRecords(erased: $deleted);
    }
}
