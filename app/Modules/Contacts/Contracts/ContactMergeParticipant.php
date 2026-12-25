<?php

namespace App\Modules\Contacts\Contracts;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;

/**
 * Moves one kind of another module's records when two contacts are merged
 * (DES-0001 D5, DES-0007 "Duplicates and merge"), for example Pipelines the
 * deals. Registered with `ContactMergeParticipants`; `MergeContacts` calls
 * every participant in its transaction.
 */
interface ContactMergeParticipant
{
    /**
     * What moves, in the plural, such as "Deals".
     */
    public function label(): string;

    /**
     * How many of them the contact has, without deleted ones.
     */
    public function count(Contact $contact): int;

    /**
     * Gives all of them to the survivor, deleted ones included, so that
     * nothing refers to the merged contact any more.
     */
    public function move(Contact $merged, Contact $survivor, ?User $actor): void;
}
