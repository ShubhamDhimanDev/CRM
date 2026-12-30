<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Models\ConsentRecord;
use App\Modules\Communications\Models\MarketingOptOut;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Whether a customer may get follow-up emails and SMS (DES-0025). They may until
 * they unsubscribe; that counts for the contact and for the address or phone
 * number, also when it belongs to another contact.
 *
 * Campaigns ask for more: a consent the customer gave (DES-0033), one for
 * emails and one for SMS (DES-0034). Unsubscribing takes back both.
 */
class MarketingConsent
{
    public function allows(Contact $contact): bool
    {
        return ! $this->optOutsOf($contact)->exists();
    }

    /**
     * For a message that was written before the customer unsubscribed.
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
     * The consent to marketing messages to this address or phone number, null
     * without one.
     */
    public function given(int $contactId, ?string $address, ChannelType $channel = ChannelType::Email): ?ConsentRecord
    {
        return $address === null ? null : ConsentRecord::query()
            ->where('contact_id', $contactId)
            ->where(ConsentRecord::columnFor($channel), mb_strtolower(trim($address)))
            ->whereNull('withdrawn_at')
            ->with('creator')
            ->first();
    }

    /**
     * Every consent in force of the contact, or for the address or number.
     *
     * @param  ChannelType|null  $channel  Null for all
     * @return Builder<ConsentRecord>
     */
    public function givenBy(int $contactId, ?string $address, ?ChannelType $channel = null): Builder
    {
        $address = mb_strtolower(trim((string) $address));

        return ConsentRecord::query()
            ->whereNull('withdrawn_at')
            ->when($channel !== null, fn (Builder $query): Builder => $query->whereNotNull(ConsentRecord::columnFor($channel ?? ChannelType::Email)))
            ->where(fn (Builder $query): Builder => $query
                ->where('contact_id', $contactId)
                ->when($address !== '', fn (Builder $query): Builder => $query->orWhere('email', $address)->orWhere('phone', $address)));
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
    public function constrain(Builder $contacts, bool $isGiven = true, ChannelType $channel = ChannelType::Email): Builder
    {
        $consents = ConsentRecord::query()
            ->whereColumn('marketing_consents.contact_id', 'contacts.id')
            ->whereColumn('marketing_consents.'.ConsentRecord::columnFor($channel), 'contacts.'.self::contactColumnFor($channel))
            ->whereNull('marketing_consents.withdrawn_at');
        $optOuts = MarketingOptOut::query()->whereColumn('marketing_opt_outs.contact_id', 'contacts.id');

        return $isGiven
            ? $contacts->whereExists($consents)->whereNotExists($optOuts)
            : $contacts->where(fn (Builder $query): Builder => $query->whereNotExists($consents)->orWhereExists($optOuts));
    }

    /**
     * The column of `contacts` with the address messages of a channel go to.
     *
     * @return 'email_normalized'|'phone_e164'
     */
    public static function contactColumnFor(ChannelType $channel): string
    {
        return match ($channel) {
            ChannelType::Email => 'email_normalized',
            ChannelType::Sms => 'phone_e164',
        };
    }

    /**
     * @return Builder<MarketingOptOut>
     */
    public function optOutsOf(Contact $contact): Builder
    {
        return $this->query($contact->id, $contact->email, $contact->phone_e164);
    }

    /**
     * @return Builder<MarketingOptOut>
     */
    private function query(int $contactId, ?string ...$addresses): Builder
    {
        $hashes = array_values(array_filter(array_map(MarketingOptOut::hashOf(...), $addresses)));

        return MarketingOptOut::query()->where(fn (Builder $query): Builder => $query
            ->where('contact_id', $contactId)
            ->when($hashes !== [], fn (Builder $query): Builder => $query->orWhereIn('address_hash', $hashes)));
    }
}
