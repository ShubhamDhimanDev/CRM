<?php

namespace App\Modules\Activities\Actions;

use App\Modules\Activities\Models\Activity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Changes entries another module wrote about its own records, when what they
 * are about changed: an email conversation moved to a deal or made private
 * (DES-0012). Nothing else rewrites the timeline.
 */
class ChangeTimelineEntries
{
    /**
     * Shows the entries about these records on another record's timeline, or
     * on the contact's only.
     *
     * @param  string  $subjectType  A morph alias
     * @param  list<int>  $subjectIds
     */
    public function move(string $subjectType, array $subjectIds, ?Model $context): void
    {
        foreach (array_chunk($subjectIds, 500) as $ids) {
            Activity::query()
                ->where('subject_type', $subjectType)
                ->whereIn('subject_id', $ids)
                ->toBase()
                ->update(['context_type' => $context?->getMorphClass(), 'context_id' => $context?->getKey()]);
        }
    }

    /**
     * Gives the entries of a type about a record another line.
     */
    public function summarise(Model $subject, string $type, string $summary): void
    {
        Activity::query()
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->where('type', $type)
            ->toBase()
            ->update(['summary' => Str::limit($summary, RecordTimelineEntry::SUMMARY_MAX - 3)]);
    }
}
