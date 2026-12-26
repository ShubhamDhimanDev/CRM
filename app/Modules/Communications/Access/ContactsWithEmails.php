<?php

namespace App\Modules\Communications\Access;

use App\Modules\Communications\Models\EmailThread;
use App\Modules\Contacts\Contracts\ContactDeletionGuard;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Builder;

/**
 * A contact with logged emails cannot be deleted, as with other messages.
 */
class ContactsWithEmails implements ContactDeletionGuard
{
    public function refusal(Contact $contact): ?string
    {
        $count = EmailThread::query()->whereHas('contacts', fn (Builder $contacts) => $contacts->whereKey($contact->id))->count();

        return $count === 0 ? null : trans_choice('This contact still has :count email conversation and cannot be deleted.|This contact still has :count email conversations and cannot be deleted.', $count, ['count' => $count]);
    }
}
