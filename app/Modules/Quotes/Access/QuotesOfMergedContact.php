<?php

namespace App\Modules\Quotes\Access;

use App\Models\User;
use App\Modules\Contacts\Contracts\ContactMergeParticipant;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Quotes\Models\Quote;

/**
 * Gives the quotes of a merged contact to the survivor (DES-0009
 * "Listeners"). The stored PDF keeps the name it was sent with.
 */
class QuotesOfMergedContact implements ContactMergeParticipant
{
    public function label(): string
    {
        return __('Quotes');
    }

    public function count(Contact $contact): int
    {
        return Quote::query()->where('contact_id', $contact->id)->count();
    }

    public function move(Contact $merged, Contact $survivor, ?User $actor): void
    {
        Quote::query()->where('contact_id', $merged->id)->toBase()->update(['contact_id' => $survivor->id]);
    }
}
