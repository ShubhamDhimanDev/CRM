<?php

namespace App\Modules\Portal\Actions;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Portal\Models\PortalEmailHold;
use App\Modules\Portal\Queries\CustomerDocuments;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Opens the portal for the new email address of a contact (DES-0031 P13). The
 * caller authorises viewing the contact.
 */
class ApprovePortalEmail
{
    public const string AUDIT_EVENT = 'portal.email.approved';

    public function __construct(
        private readonly CustomerDocuments $documents,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @param  string  $email  The address the user saw
     *
     * @throws AuthorizationException when a document of the customer is hidden from the user
     * @throws ValidationException keyed `email`
     */
    public function handle(User $user, Contact $contact, string $email): void
    {
        DB::transaction(function () use ($user, $contact, $email): void {
            $contact = Contact::query()->lockForUpdate()->findOrFail($contact->id);

            if (! $this->documents->allVisibleTo($user, [$contact->id])) {
                throw new AuthorizationException;
            }

            if ($contact->email_normalized !== mb_strtolower(trim($email)) || PortalEmailHold::query()->where('contact_id', $contact->id)->delete() === 0) {
                throw ValidationException::withMessages(['email' => __('The address was changed or approved meanwhile. Reload the page.')]);
            }

            $this->recordAudit->handle(new AuditEntry(event: self::AUDIT_EVENT, subject: $contact, actorId: $user->id));
        });
    }
}
