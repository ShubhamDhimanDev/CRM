<?php

namespace App\Modules\Scheduling\Access;

use App\Models\User;
use App\Modules\Contacts\Contracts\ContactMergeParticipant;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Scheduling\Models\ServiceReminder;

/**
 * Gives the service reminders of a merged contact to the survivor (DES-0028).
 */
class ServiceRemindersOfMergedContact implements ContactMergeParticipant
{
    public function label(): string
    {
        return __('Service reminders');
    }

    public function count(Contact $contact): int
    {
        return ServiceReminder::query()->where('contact_id', $contact->id)->count();
    }

    public function move(Contact $merged, Contact $survivor, ?User $actor): void
    {
        ServiceReminder::query()->where('contact_id', $merged->id)->toBase()->update(['contact_id' => $survivor->id]);
    }
}
