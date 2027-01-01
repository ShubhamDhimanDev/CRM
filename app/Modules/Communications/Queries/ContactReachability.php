<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Model;

/**
 * Whether messages can reach a customer (DES-0008 "Sending"): the contact
 * has an email address that emails did not come back from (DES-0039) or, while an SMS service is connected, a phone number.
 */
class ContactReachability
{
    public function __construct(
        private readonly MessageChannels $channels,
        private readonly BouncedAddresses $bounced,
    ) {}

    public function isReachable(Contact $contact): bool
    {
        return array_any(ChannelType::cases(), fn (ChannelType $channel): bool => $this->addressFor($contact, $channel) !== null);
    }

    /**
     * Where messages of a channel go for this contact, or null when they cannot.
     */
    public function addressFor(Contact $contact, ChannelType $channel): ?string
    {
        $address = trim((string) match ($channel) {
            ChannelType::Email => $contact->email,
            ChannelType::Sms => $contact->phone_e164,
        });

        return $address !== '' && $this->channels->has($channel) && ($channel !== ChannelType::Email || ! $this->hasBounced($contact)) ? $address : null;
    }

    /**
     * Whether emails to the contact's address came back.
     */
    public function hasBounced(Contact $contact): bool
    {
        return $this->bounced->find($contact->email) !== null;
    }

    /**
     * Whether the contact of a record, such as a deal or an invoice, can be reached.
     */
    public function isReachableThrough(Model $record): bool
    {
        $contact = $this->contactOf($record);

        return $contact !== null && $this->isReachable($contact);
    }

    /**
     * The contact a record is about, or null when it has none.
     */
    public function contactOf(Model $record): ?Contact
    {
        $contact = $record instanceof Contact ? $record : ($record->isRelation('contact') ? $record->getRelationValue('contact') : null);

        return $contact instanceof Contact ? $contact : null;
    }
}
