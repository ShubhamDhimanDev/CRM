<?php

namespace App\Modules\Communications\Access;

use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Contacts\Contracts\ContactDeletionGuard;
use App\Modules\Contacts\Models\Contact;

/**
 * A contact who was written to cannot be deleted: the messages are the
 * record of what the customer was told.
 */
class ContactsWithMessages implements ContactDeletionGuard
{
    public function refusal(Contact $contact): ?string
    {
        $count = CustomerMessage::query()->where('contact_id', $contact->id)->count();

        return $count === 0 ? null : trans_choice('This contact still has :count message and cannot be deleted.|This contact still has :count messages and cannot be deleted.', $count, ['count' => $count]);
    }
}
