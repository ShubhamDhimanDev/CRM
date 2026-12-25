<?php

namespace App\Modules\Quotes\Access;

use App\Modules\Contacts\Contracts\ContactDeletionGuard;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;

/**
 * A contact with a draft, sent or accepted quote cannot be deleted. Replaced
 * and cancelled quotes do not count; they keep showing the deleted contact.
 */
class ContactsWithQuotes implements ContactDeletionGuard
{
    public function refusal(Contact $contact): ?string
    {
        $count = Quote::query()->where('contact_id', $contact->id)->whereNotIn('status', [QuoteStatus::Superseded, QuoteStatus::Cancelled])->count();

        return $count === 0 ? null : trans_choice('This contact still has :count quote and cannot be deleted.|This contact still has :count quotes and cannot be deleted.', $count, ['count' => $count]);
    }
}
