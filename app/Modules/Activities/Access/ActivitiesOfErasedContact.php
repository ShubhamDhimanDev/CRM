<?php

namespace App\Modules\Activities\Access;

use App\Modules\Activities\Models\Activity;
use App\Modules\Activities\Models\PhoneCall;
use App\Modules\Activities\Models\Task;
use App\Modules\Contacts\Contracts\ContactErasureParticipant;
use App\Modules\Contacts\Data\ErasedRecords;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Contracts\RecordTraceEraser;
use App\Modules\Platform\Data\RecordIds;
use Illuminate\Database\Eloquent\Builder;

/**
 * Deletes the timeline and the tasks of an erased contact, deleted ones
 * included, and those of every record that was erased with it (DES-0013).
 */
class ActivitiesOfErasedContact implements ContactErasureParticipant, RecordTraceEraser
{
    public function label(): string
    {
        return __('Timeline entries and tasks');
    }

    public function count(Contact $contact): int
    {
        return Activity::withTrashed()->where('contact_id', $contact->id)->count()
            + Task::withTrashed()->where('contact_id', $contact->id)->count();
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
        PhoneCall::query()->where('contact_id', $contact->id)->when($contact->phone_e164 !== null, fn (Builder $calls) => $calls->orWhere('phone', $contact->phone_e164))->delete();

        return new ErasedRecords(erased: $this->delete(
            Activity::withTrashed()->where('contact_id', $contact->id),
            Task::withTrashed()->where('contact_id', $contact->id),
        ));
    }

    public function eraseTraces(RecordIds $records): RecordIds
    {
        $deleted = new RecordIds;

        foreach ($records->chunks() as [$alias, $ids]) {
            $deleted->merge($this->delete(
                Activity::withTrashed()->where(fn (Builder $entries) => $entries
                    ->where(fn (Builder $entry) => $entry->where('subject_type', $alias)->whereIn('subject_id', $ids))
                    ->orWhere(fn (Builder $entry) => $entry->where('context_type', $alias)->whereIn('context_id', $ids))),
                Task::withTrashed()->where('context_type', $alias)->whereIn('context_id', $ids),
            ));
        }

        return $deleted;
    }

    /**
     * @param  Builder<Activity>  $activities
     * @param  Builder<Task>  $tasks
     */
    private function delete(Builder $activities, Builder $tasks): RecordIds
    {
        $activityIds = array_values($activities->get(['id'])->map(fn (Activity $activity): int => $activity->id)->all());
        $taskIds = array_values($tasks->get(['id'])->map(fn (Task $task): int => $task->id)->all());

        foreach (array_chunk($activityIds, RecordIds::CHUNK) as $chunk) {
            Activity::withTrashed()->whereKey($chunk)->toBase()->delete();
        }

        foreach (array_chunk($taskIds, RecordIds::CHUNK) as $chunk) {
            Task::withTrashed()->whereKey($chunk)->toBase()->delete();
        }

        return (new RecordIds)->add(Activity::ALIAS, $activityIds)->add(Task::ALIAS, $taskIds);
    }
}
