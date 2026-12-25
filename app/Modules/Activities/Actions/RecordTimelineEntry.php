<?php

namespace App\Modules\Activities\Actions;

use App\Modules\Activities\Contracts\TimelineEntryTypeRegistry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Activities\Events\ActivityLogged;
use App\Modules\Activities\Models\Activity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Writes one timeline entry and dispatches `ActivityLogged` after commit
 * (DES-0007 "Timeline and tasks"). Call it inside the caller's transaction
 * so the entry is saved with the change it records.
 */
class RecordTimelineEntry
{
    public const int SUMMARY_MAX = 255;

    public function __construct(private readonly TimelineEntryTypeRegistry $types) {}

    /**
     * @throws InvalidArgumentException for an unregistered type
     */
    public function handle(TimelineEntry $entry): Activity
    {
        $type = $this->types->get($entry->type);

        $activity = Activity::query()->create([
            'type' => $type->key,
            'subject_type' => $entry->subject->getMorphClass(),
            'subject_id' => $entry->subject->getKey(),
            'context_type' => $entry->context?->getMorphClass(),
            'context_id' => $entry->context?->getKey(),
            'contact_id' => $entry->contactId,
            'actor_id' => $entry->actor?->id,
            'occurred_at' => $entry->occurredAt ?? CarbonImmutable::now(),
            'summary' => Str::limit($entry->summary, self::SUMMARY_MAX - 3),
            'body' => $entry->body,
            'properties' => $entry->properties === [] ? null : $entry->properties,
            'counts_as_contact' => $entry->countsAsContact ?? $type->countsAsContact,
        ]);

        DB::afterCommit(fn () => ActivityLogged::dispatch(
            $activity->id,
            $activity->type,
            $activity->context_type,
            $activity->context_id,
            $activity->contact_id,
            $activity->counts_as_contact,
            $activity->occurred_at->toIso8601String(),
        ));

        return $activity;
    }
}
