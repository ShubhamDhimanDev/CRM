<?php

namespace App\Modules\Contacts\Contracts;

use App\Modules\Contacts\Data\ErasedRecords;
use App\Modules\Contacts\Data\RecordLink;
use App\Modules\Contacts\Models\Contact;

/**
 * Erases one kind of another module's records when the personal data of a
 * contact is erased (DES-0013), for example Scheduling the addresses of the
 * jobs. Registered with `ContactErasureParticipants`; client custom code
 * registers its own here too.
 */
interface ContactErasureParticipant
{
    /**
     * What is erased, in the plural, such as "Booked jobs".
     */
    public function label(): string;

    /**
     * How many of them the contact has.
     */
    public function count(Contact $contact): int;

    /**
     * What has to be finished before the contact can be erased, such as an
     * open deal (rule E2). Asked again in the transaction.
     *
     * @return list<RecordLink> The label is a sentence without names
     */
    public function refusals(Contact $contact): array;

    /**
     * The documents that stay with the customer's name, such as issued
     * invoices.
     *
     * @return list<RecordLink>
     */
    public function kept(Contact $contact): array;

    /**
     * Erases them for good, in the transaction of `EraseContact`. Writes past
     * the model events: an audit entry would repeat what is removed.
     */
    public function erase(Contact $contact): ErasedRecords;
}
