<?php

namespace App\Modules\Activities\Access;

use App\Models\User;
use App\Modules\Activities\Models\Task;
use App\Modules\Contacts\Contracts\ContactMergeParticipant;
use App\Modules\Contacts\Models\Contact;

/**
 * Gives the tasks of a merged contact, and those linked to the contact
 * itself, to the survivor (DES-0007 "Duplicates and merge").
 */
class TasksOfMergedContact implements ContactMergeParticipant
{
    public function label(): string
    {
        return __('Tasks');
    }

    public function count(Contact $contact): int
    {
        return Task::query()->where('contact_id', $contact->id)->count();
    }

    public function move(Contact $merged, Contact $survivor, ?User $actor): void
    {
        Task::withTrashed()->where('context_type', Contact::ALIAS)->where('context_id', $merged->id)->update(['context_id' => $survivor->id]);
        Task::withTrashed()->where('contact_id', $merged->id)->update(['contact_id' => $survivor->id]);
    }
}
