<?php

namespace App\Modules\Communications\Access;

use App\Models\User;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\MarketingOptOut;
use App\Modules\Contacts\Contracts\ContactMergeParticipant;
use App\Modules\Contacts\Models\Contact;

/**
 * Gives the messages of a merged contact to the survivor. An email still
 * waiting goes to the address it was written for. The survivor is unsubscribed
 * when one of the two was.
 */
class MessagesOfMergedContact implements ContactMergeParticipant
{
    public function label(): string
    {
        return __('Messages');
    }

    public function count(Contact $contact): int
    {
        return CustomerMessage::query()->where('contact_id', $contact->id)->count();
    }

    public function move(Contact $merged, Contact $survivor, ?User $actor): void
    {
        CustomerMessage::query()->where('contact_id', $merged->id)->toBase()->update(['contact_id' => $survivor->id]);

        MarketingOptOut::query()->where('contact_id', $merged->id)->update(['contact_id' => $survivor->id]);

        CustomerMessage::query()
            ->where('context_type', Contact::ALIAS)
            ->where('context_id', $merged->id)
            ->toBase()
            ->update(['context_id' => $survivor->id]);
    }
}
