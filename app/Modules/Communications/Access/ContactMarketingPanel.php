<?php

namespace App\Modules\Communications\Access;

use App\Models\User;
use App\Modules\Communications\CommunicationsModule;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Models\ConsentRecord;
use App\Modules\Communications\Queries\MarketingConsent;
use App\Modules\Communications\Queries\MessageChannels;
use App\Modules\Contacts\Data\ContactPanel;
use App\Modules\Contacts\Models\Contact;

/**
 * The contact page's panel about follow-up emails and SMS (DES-0025): whether the
 * customer gets them, and since when not. Also whether they agreed to
 * marketing emails and SMS, which campaigns need (DES-0033, DES-0034). SMS show
 * once a service is connected.
 *
 * @phpstan-type ConsentProps array{since: string, source: string, wording: string|null, by: string|null}
 */
class ContactMarketingPanel
{
    public function __construct(
        private readonly MarketingConsent $consent,
        private readonly MessageChannels $channels,
    ) {}

    public function panel(): ContactPanel
    {
        return new ContactPanel(
            key: 'communications.marketing',
            label: __('Follow-up messages'),
            module: CommunicationsModule::key(),
            component: 'communications/contact-marketing',
            props: $this->props(...),
            order: 90,
            permission: Contact::VIEW_PERMISSION,
        );
    }

    /**
     * @return array{contactId: int, isAllowed: bool, since: string|null, by: string|null, canChange: bool, hasEmail: bool, consent: ConsentProps|null, sms: array{hasPhone: bool, consent: ConsentProps|null}|null}|null
     */
    public function props(Contact $contact, User $user): ?array
    {
        if ($contact->trashed() || $contact->erased_at !== null) {
            return null;
        }

        $optOut = $this->consent->latestOptOut($contact);
        $email = $optOut === null ? $this->consent->given($contact->id, $contact->email) : null;
        $sms = $optOut === null ? $this->consent->given($contact->id, $contact->phone_e164, ChannelType::Sms) : null;

        return [
            'contactId' => $contact->id,
            'isAllowed' => $optOut === null,
            'since' => $optOut?->created_at?->toIso8601String(),
            'by' => $optOut?->creator?->name,
            'canChange' => $user->can('update', $contact),
            'hasEmail' => $contact->email !== null,
            'consent' => $this->describe($email),
            'sms' => $sms === null && ! $this->channels->has(ChannelType::Sms) ? null : [
                'hasPhone' => $contact->phone_e164 !== null,
                'consent' => $this->describe($sms),
            ],
        ];
    }

    /**
     * @return ConsentProps|null
     */
    private function describe(?ConsentRecord $consent): ?array
    {
        return $consent === null ? null : [
            'since' => $consent->given_at->toIso8601String(),
            'source' => __($consent->source->label()),
            'wording' => $consent->wording,
            'by' => $consent->creator?->name,
        ];
    }
}
