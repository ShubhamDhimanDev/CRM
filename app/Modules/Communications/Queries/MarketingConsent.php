<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Models\ConsentRecord;
use App\Modules\Communications\Models\MarketingOptOut;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Whether a customer may get follow-up emails (DES-0025). They may until they
 * unsubscribe; that counts for the contact and for the address, also when the
 * address belongs to another contact.
 *
 * Campaigns ask for more: a consent the customer gave (DES-0033). Unsubscribing
 * takes it back.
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
     * The consent to marketing emails for this address, null without one.
     */
    public function given(int $contactId, ?string $address): ?ConsentRecord
    {
        return $address === null ? null : ConsentRecord::query()
            ->where('contact_id', $contactId)
            ->where('email', mb_strtolower(trim($address)))
            ->whereNull('withdrawn_at')
            ->with('creator')
            ->first();
    }

    /**
     * Every consent in force of the contact, or for the address.
     *
     * @return Builder<ConsentRecord>
     */
    public function givenBy(int $contactId, ?string $address): Builder
    {
        return ConsentRecord::query()
            ->whereNull('withdrawn_at')
            ->where(fn (Builder $query): Builder => $query
                ->where('contact_id', $contactId)
                ->when($address !== null, fn (Builder $query): Builder => $query->orWhere('email', mb_strtolower(trim((string) $address)))));
    }

    /**
     * Limits a query of contacts to those a campaign may write to, or to the
     * others.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $contacts
     * @return Builder<TModel>
     */
    public function constrain(Builder $contacts, bool $isGiven = true): Builder
    {
        $consents = ConsentRecord::query()
            ->whereColumn('marketing_consents.contact_id', 'contacts.id')
            ->whereColumn('marketing_consents.email', 'contacts.email_normalized')
            ->whereNull('marketing_consents.withdrawn_at');
        $optOuts = MarketingOptOut::query()->whereColumn('marketing_opt_outs.contact_id', 'contacts.id');

        return $isGiven
            ? $contacts->whereExists($consents)->whereNotExists($optOuts)
            : $contacts->where(fn (Builder $query): Builder => $query->whereNotExists($consents)->orWhereExists($optOuts));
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
