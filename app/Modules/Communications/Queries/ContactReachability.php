<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Model;

/**
 * Whether messages can reach a customer (DES-0008 "Sending"): the contact
 * has an email address. SMS joins with its adapter (plan row 91).
 */
class ContactReachability
{
    public function isReachable(Contact $contact): bool
    {
        return trim((string) $contact->email) !== '';
    }

    /**
     * Whether the contact of a record, such as a deal or an invoice, can be reached.
     */
    public function isReachableThrough(Model $record): bool
    {
        $contact = $record instanceof Contact ? $record : ($record->isRelation('contact') ? $record->getRelationValue('contact') : null);

        return $contact instanceof Contact && $this->isReachable($contact);
    }
}
