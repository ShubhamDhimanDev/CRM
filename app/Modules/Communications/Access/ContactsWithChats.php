<?php

namespace App\Modules\Communications\Access;

use App\Modules\Communications\Models\Chat;
use App\Modules\Contacts\Contracts\ContactDeletionGuard;
use App\Modules\Contacts\Models\Contact;

/**
 * A contact with chats cannot be deleted, as with other messages.
 */
class ContactsWithChats implements ContactDeletionGuard
{
    public function refusal(Contact $contact): ?string
    {
        $count = Chat::query()->where('contact_id', $contact->id)->count();

        return $count === 0 ? null : trans_choice('This contact still has :count chat and cannot be deleted.|This contact still has :count chats and cannot be deleted.', $count, ['count' => $count]);
    }
}
