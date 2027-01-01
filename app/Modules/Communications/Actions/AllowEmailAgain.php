<?php

namespace App\Modules\Communications\Actions;

use App\Models\User;
use App\Modules\Activities\Actions\RecordTimelineEntry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Communications\Data\MessageNotDelivered;
use App\Modules\Communications\Models\BouncedAddress;
use App\Modules\Communications\Queries\BouncedAddresses;
use App\Modules\Communications\Queries\EmailServices;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Support\Facades\DB;

/**
 * Lets the CRM write to an address again that emails came back from
 * (DES-0039), at the email service too. Nothing is sent again by itself. The
 * caller authorises changing the contact.
 */
class AllowEmailAgain
{
    /**
     * Timeline entry type.
     */
    public const string ALLOWED = 'communications.email_allowed';

    public function __construct(
        private readonly BouncedAddresses $bounced,
        private readonly EmailServices $services,
        private readonly RecordTimelineEntry $recordTimelineEntry,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @throws MessageNotDelivered with the reason, when the email service keeps the address blocked
     */
    public function handle(User $actor, Contact $contact): void
    {
        $address = $this->bounced->find($contact->email);

        if ($address === null) {
            return;
        }

        $this->services->active()?->allowAgain($address->email);

        DB::transaction(function () use ($actor, $contact, $address): void {
            // Two clicks at once: the second finds nothing to delete.
            if (BouncedAddress::query()->whereKey($address->id)->delete() === 0) {
                return;
            }

            $this->recordTimelineEntry->handle(new TimelineEntry(
                type: self::ALLOWED,
                subject: $contact,
                summary: __('Emails to the address are allowed again'),
                contactId: $contact->id,
                actor: $actor,
            ));
            $this->recordAudit->handle(new AuditEntry(event: 'communications.contact.email_allowed', subject: $contact, actorId: $actor->id));
        });
    }
}
