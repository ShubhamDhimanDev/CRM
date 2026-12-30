<?php

namespace App\Modules\Portal\Queries;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Portal\Models\PortalEmailHold;

/**
 * The panel on the contact page while a new address waits for approval
 * (DES-0031 P13).
 */
class PortalEmailPanel
{
    public function __construct(private readonly CustomerDocuments $documents) {}

    /**
     * @return array{contactId: int, email: string, by: string|null, since: string|null, canApprove: bool}|null
     */
    public function props(Contact $contact, User $user): ?array
    {
        $hold = PortalEmailHold::query()->with('changer')->where('contact_id', $contact->id)->first();

        return $hold === null ? null : [
            'contactId' => $contact->id,
            'email' => $hold->email,
            'by' => $hold->changer?->name,
            'since' => $hold->updated_at?->toIso8601String(),
            'canApprove' => $this->documents->allVisibleTo($user, [$contact->id]),
        ];
    }
}
