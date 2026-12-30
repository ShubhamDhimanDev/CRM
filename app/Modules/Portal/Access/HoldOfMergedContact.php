<?php

namespace App\Modules\Portal\Access;

use App\Models\User;
use App\Modules\Contacts\Contracts\ContactMergeParticipant;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Portal\Actions\HoldPortalEmail;
use App\Modules\Portal\Models\PortalEmailHold;

/**
 * Checks who may open the portal when two contacts become one (DES-0031 P13).
 */
class HoldOfMergedContact implements ContactMergeParticipant
{
    public function __construct(private readonly HoldPortalEmail $holdPortalEmail) {}

    public function label(): string
    {
        return __('Portal approvals');
    }

    public function count(Contact $contact): int
    {
        return PortalEmailHold::query()->where('contact_id', $contact->id)->count();
    }

    public function move(Contact $merged, Contact $survivor, ?User $actor): void
    {
        $this->holdPortalEmail->merged($merged, $survivor, $actor);
    }
}
