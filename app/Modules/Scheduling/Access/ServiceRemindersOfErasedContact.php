<?php

namespace App\Modules\Scheduling\Access;

use App\Modules\Contacts\Contracts\ContactErasureParticipant;
use App\Modules\Contacts\Data\ErasedRecords;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Data\RecordIds;
use App\Modules\Scheduling\Models\ServiceReminder;

/**
 * Deletes the service reminders of an erased contact (DES-0013, DES-0028).
 */
class ServiceRemindersOfErasedContact implements ContactErasureParticipant
{
    public function label(): string
    {
        return __('Service reminders');
    }

    public function count(Contact $contact): int
    {
        return ServiceReminder::query()->where('contact_id', $contact->id)->count();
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
        $ids = array_values(array_map(intval(...), ServiceReminder::query()->where('contact_id', $contact->id)->pluck('id')->all()));

        ServiceReminder::query()->where('contact_id', $contact->id)->toBase()->delete();

        return new ErasedRecords(erased: (new RecordIds)->add(ServiceReminder::ALIAS, $ids));
    }
}
