<?php

namespace App\Modules\Portal\Actions;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Portal\Models\PortalEmailHold;
use App\Modules\Portal\Queries\CustomerDocuments;

/**
 * Keeps the portal closed for the new email address of a contact, unless the
 * one who changed it may see all quotes, invoices and bookings of the
 * customer (DES-0031 P13). Otherwise somebody could enter their own address
 * and read them as the customer. Runs in the transaction of the change; a
 * change without a user, such as an import, is held too.
 */
class HoldPortalEmail
{
    public const string AUDIT_EVENT = 'portal.email.held';

    public function __construct(
        private readonly CustomerDocuments $documents,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * After the address of a contact changed.
     */
    public function changed(Contact $contact, ?string $previousEmail, ?User $actor): void
    {
        $hold = PortalEmailHold::query()->where('contact_id', $contact->id)->first();

        if ($hold !== null) {
            $previousEmail = $hold->previous_email;
        }

        if ($contact->email_normalized === null || $contact->email_normalized === $previousEmail) {
            $hold?->delete();

            return;
        }

        $this->hold($contact, $previousEmail, [$contact->id], $actor);
    }

    /**
     * When two contacts become one: the address of the survivor now opens the
     * documents of both. Called before or after the documents moved.
     */
    public function merged(Contact $merged, Contact $survivor, ?User $actor): void
    {
        $wasHeld = PortalEmailHold::query()->where('contact_id', $merged->id)->delete() > 0;
        PortalEmailHold::query()->where('contact_id', $survivor->id)->update(['previous_email' => null]);

        if ($survivor->email_normalized !== null && ($wasHeld || $survivor->email_normalized !== $merged->email_normalized)) {
            $this->hold($survivor, null, [$survivor->id, $merged->id], $actor);
        }
    }

    /**
     * @param  non-empty-list<int>  $contactIds
     */
    private function hold(Contact $contact, ?string $previousEmail, array $contactIds, ?User $actor): void
    {
        if ($this->documents->allVisibleTo($actor, $contactIds)) {
            PortalEmailHold::query()->where('contact_id', $contact->id)->delete();

            return;
        }

        PortalEmailHold::query()->updateOrCreate(['contact_id' => $contact->id], [
            'email' => $contact->email_normalized,
            'previous_email' => $previousEmail,
            'changed_by' => $actor?->id,
        ]);
        $this->recordAudit->handle(new AuditEntry(event: self::AUDIT_EVENT, subject: $contact));
    }
}
