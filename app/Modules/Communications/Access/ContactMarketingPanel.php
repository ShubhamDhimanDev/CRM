<?php

namespace App\Modules\Communications\Access;

use App\Models\User;
use App\Modules\Communications\CommunicationsModule;
use App\Modules\Communications\Queries\MarketingConsent;
use App\Modules\Contacts\Data\ContactPanel;
use App\Modules\Contacts\Models\Contact;

/**
 * The contact page's panel about follow-up emails (DES-0025): whether the
 * customer gets them, and since when not. Also whether they agreed to
 * marketing emails, which campaigns need (DES-0033).
 */
class ContactMarketingPanel
{
    public function __construct(private readonly MarketingConsent $consent) {}

    public function panel(): ContactPanel
    {
        return new ContactPanel(
            key: 'communications.marketing',
            label: __('Follow-up emails'),
            module: CommunicationsModule::key(),
            component: 'communications/contact-marketing',
            props: $this->props(...),
            order: 90,
            permission: Contact::VIEW_PERMISSION,
        );
    }

    /**
     * @return array{contactId: int, isAllowed: bool, since: string|null, by: string|null, canChange: bool, hasEmail: bool, consent: array{since: string, source: string, wording: string|null, by: string|null}|null}|null
     */
    public function props(Contact $contact, User $user): ?array
    {
        if ($contact->trashed() || $contact->erased_at !== null) {
            return null;
        }

        $optOut = $this->consent->latestOptOut($contact);
        $consent = $optOut === null ? $this->consent->given($contact->id, $contact->email) : null;

        return [
            'contactId' => $contact->id,
            'isAllowed' => $optOut === null,
            'since' => $optOut?->created_at?->toIso8601String(),
            'by' => $optOut?->creator?->name,
            'canChange' => $user->can('update', $contact),
            'hasEmail' => $contact->email !== null,
            'consent' => $consent === null ? null : [
                'since' => $consent->given_at->toIso8601String(),
                'source' => __($consent->source->label()),
                'wording' => $consent->wording,
                'by' => $consent->creator?->name,
            ],
        ];
    }
}
