<?php

namespace App\Modules\Communications\Access;

use App\Models\User;
use App\Modules\Communications\Models\Chat;
use App\Modules\Contacts\Contracts\ContactMergeParticipant;
use App\Modules\Contacts\Models\Contact;

/**
 * Gives the chats of a merged contact to the survivor.
 */
class ChatsOfMergedContact implements ContactMergeParticipant
{
    public function label(): string
    {
        return __('Chats');
    }

    public function count(Contact $contact): int
    {
        return Chat::query()->where('contact_id', $contact->id)->count();
    }

    public function move(Contact $merged, Contact $survivor, ?User $actor): void
    {
        Chat::query()->where('contact_id', $merged->id)->update(['contact_id' => $survivor->id]);
    }
}
