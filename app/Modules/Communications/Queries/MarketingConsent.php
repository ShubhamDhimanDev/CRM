<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Models\MarketingOptOut;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Builder;

/**
 * Whether a customer may get follow-up emails (DES-0025). They may until they
 * unsubscribe; that counts for the contact and for the address, also when the
 * address belongs to another contact.
 */
class MarketingConsent
{
    public function allows(Contact $contact): bool
    {
        return ! $this->optOutsOf($contact)->exists();
    }

    /**
     * For an email that was written before the customer unsubscribed.
     */
    public function allowsAddress(int $contactId, ?string $address): bool
    {
        return ! $this->query($contactId, $address)->exists();
    }

    public function latestOptOut(Contact $contact): ?MarketingOptOut
    {
        return $this->optOutsOf($contact)->with('creator')->latest('id')->first();
    }

    /**
     * @return Builder<MarketingOptOut>
     */
    public function optOutsOf(Contact $contact): Builder
    {
        return $this->query($contact->id, $contact->email);
    }

    /**
     * @return Builder<MarketingOptOut>
     */
    private function query(int $contactId, ?string $address): Builder
    {
        $hash = MarketingOptOut::hashOf($address);

        return MarketingOptOut::query()->where(fn (Builder $query): Builder => $query
            ->where('contact_id', $contactId)
            ->when($hash !== null, fn (Builder $query): Builder => $query->orWhere('address_hash', $hash)));
    }
}
