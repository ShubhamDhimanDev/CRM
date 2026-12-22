<?php

namespace App\Modules\Pipelines\Access;

use App\Modules\Contacts\Contracts\ContactDeletionGuard;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;

/**
 * A contact with deals cannot be deleted (DES-0007 "Contacts", amended by
 * TASK-0049): the deals would lose their contact. Deleted deals do not
 * count.
 */
class ContactsWithDeals implements ContactDeletionGuard
{
    public function refusal(Contact $contact): ?string
    {
        $deals = Deal::query()->where('contact_id', $contact->id)->count();

        return $deals === 0 ? null : trans_choice('This contact still has :count deal. Delete or move it first.|This contact still has :count deals. Delete or move them first.', $deals, ['count' => $deals]);
    }
}
