<?php

namespace App\Modules\Portal\Access;

use App\Modules\Contacts\Contracts\ContactErasureParticipant;
use App\Modules\Contacts\Data\ErasedRecords;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Portal\Models\PortalEmailHold;

/**
 * Deletes the addresses the portal keeps of an erased contact (DES-0013).
 */
class HoldOfErasedContact implements ContactErasureParticipant
{
    public function label(): string
    {
        return __('Portal approvals');
    }

    public function count(Contact $contact): int
    {
        return PortalEmailHold::query()->where('contact_id', $contact->id)->count();
    }

    public function refusals(Contact $contact): array
    {
        return [];
    }

    public function kept(Contact $contact): array
    {
        return [];
    }

    public function erase(Contact $contact): ErasedRecords
    {
        PortalEmailHold::query()->where('contact_id', $contact->id)->delete();

        return new ErasedRecords;
    }
}
