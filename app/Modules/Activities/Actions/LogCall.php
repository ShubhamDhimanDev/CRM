<?php

namespace App\Modules\Activities\Actions;

use App\Models\User;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Activities\Data\TimelineTarget;
use App\Modules\Activities\Enums\CallDirection;
use App\Modules\Activities\Enums\CallOutcome;
use App\Modules\Activities\Models\Activity;
use App\Modules\Contacts\Actions\EnsureContactNotErased;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Logs a phone call on a record's timeline (DES-0007 K17). A call counts as
 * a contact with the customer, so it sets the deal's first-response time.
 * Call logs cannot be edited; corrections are a new note.
 */
class LogCall
{
    public const int DURATION_MAX_MINUTES = 1440;

    /** How far ahead of the server clock a call time may be, for clock drift. */
    public const int FUTURE_LEEWAY_MINUTES = 5;

    public function __construct(
        private readonly ManualEntryRules $rules,
        private readonly RecordTimelineEntry $recordTimelineEntry,
        private readonly EnsureContactNotErased $ensureNotErased,
    ) {}

    /**
     * @throws ValidationException keyed `duration_minutes`, `occurred_at` or `body`
     */
    public function handle(
        User $author,
        TimelineTarget $target,
        Model $record,
        CallDirection $direction,
        CallOutcome $outcome,
        ?int $durationMinutes = null,
        ?string $body = null,
        ?CarbonImmutable $occurredAt = null,
    ): Activity {
        if ($durationMinutes !== null && ($durationMinutes < 0 || $durationMinutes > self::DURATION_MAX_MINUTES)) {
            throw ValidationException::withMessages(['duration_minutes' => __('Enter a duration between 0 and :max minutes.', ['max' => self::DURATION_MAX_MINUTES])]);
        }

        if ($occurredAt !== null && $occurredAt->isAfter(CarbonImmutable::now()->addMinutes(self::FUTURE_LEEWAY_MINUTES))) {
            throw ValidationException::withMessages(['occurred_at' => __('A call cannot be logged in the future.')]);
        }

        $body = $this->rules->body($body, isRequired: false);
        $summary = $durationMinutes
            ? __(':direction call: :outcome (:minutes min)', ['direction' => $direction->label(), 'outcome' => $outcome->label(), 'minutes' => $durationMinutes])
            : __(':direction call: :outcome', ['direction' => $direction->label(), 'outcome' => $outcome->label()]);

        return DB::transaction(function () use ($author, $target, $record, $direction, $outcome, $durationMinutes, $body, $occurredAt, $summary): Activity {
            $this->ensureNotErased->handle($target->contactIdOf($record), 'body');

            return $this->recordTimelineEntry->handle(new TimelineEntry(
                type: ManualEntryRules::CALL,
                subject: $record,
                summary: $summary,
                context: $record,
                contactId: $target->contactIdOf($record),
                actor: $author,
                body: $body,
                properties: ['direction' => $direction->value, 'outcome' => $outcome->value, 'duration_minutes' => $durationMinutes],
                occurredAt: $occurredAt,
            ));
        });
    }
}
