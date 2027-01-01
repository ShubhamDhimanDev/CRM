<?php

namespace App\Modules\Communications\Access;

use App\Models\User;
use App\Modules\Communications\CommunicationsModule;
use App\Modules\Communications\Queries\BouncedAddresses;
use App\Modules\Contacts\Data\ContactPanel;
use App\Modules\Contacts\Models\Contact;

/**
 * The contact page's panel that says that emails do not arrive (DES-0039);
 * left out for everybody else.
 */
class BouncedEmailPanel
{
    public function __construct(private readonly BouncedAddresses $bounced) {}

    public function panel(): ContactPanel
    {
        return new ContactPanel(
            key: 'communications.bounced_email',
            label: __('Emails do not arrive'),
            module: CommunicationsModule::key(),
            component: 'communications/bounced-email',
            props: $this->props(...),
            order: 5,
            permission: Contact::VIEW_PERMISSION,
        );
    }

    /**
     * @return array{contactId: int, email: string, reason: string, since: string|null, canChange: bool}|null
     */
    public function props(Contact $contact, User $user): ?array
    {
        $bounced = $contact->trashed() || $contact->erased_at !== null ? null : $this->bounced->find($contact->email);

        return $bounced === null ? null : [
            'contactId' => $contact->id,
            'email' => $bounced->email,
            'reason' => $bounced->reason,
            'since' => $bounced->created_at?->toIso8601String(),
            'canChange' => $user->can('update', $contact),
        ];
    }
}
