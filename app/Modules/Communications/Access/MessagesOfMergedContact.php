<?php

namespace App\Modules\Communications\Access;

use App\Models\User;
use App\Modules\Communications\Models\ConsentRecord;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\MarketingOptOut;
use App\Modules\Contacts\Contracts\ContactMergeParticipant;
use App\Modules\Contacts\Models\Contact;
use Carbon\CarbonImmutable;

/**
 * Gives the messages of a merged contact to the survivor. An email still
 * waiting goes to the address it was written for. The survivor is unsubscribed
 * when one of the two was, and a consent to marketing emails counts on for the
 * address it was given for.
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

        ConsentRecord::query()->where('contact_id', $merged->id)->update(['contact_id' => $survivor->id]);

        // Unsubscribing takes a consent back, also that of the other contact.
        if (MarketingOptOut::query()->where('contact_id', $survivor->id)->exists()) {
            ConsentRecord::query()->where('contact_id', $survivor->id)->whereNull('withdrawn_at')->update(['withdrawn_at' => CarbonImmutable::now()]);
        }

        CustomerMessage::query()
            ->where('context_type', Contact::ALIAS)
            ->where('context_id', $merged->id)
            ->toBase()
            ->update(['context_id' => $survivor->id]);
    }
}
