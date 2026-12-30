<?php

namespace App\Modules\Activities\Actions;

use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Activities\Enums\CallDirection;
use App\Modules\Activities\Enums\CallOutcome;
use App\Modules\Activities\Events\CustomerCallMissed;
use App\Modules\Activities\Models\PhoneCall;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Contacts\Queries\ContactMatches;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Settles a call once it is over (DES-0034): a user's call is logged as if
 * they had written it down, an answered call of a known customer too, and a
 * missed one alerts somebody or becomes a lead. The first result counts, so
 * the provider may report the end more than once.
 */
class EndPhoneCall
{
    /**
     * Timeline entry type.
     */
    public const string MISSED = 'activities.missed_call';

    public function __construct(
        private readonly TimelineTargetRegistry $targets,
        private readonly ContactMatches $contacts,
        private readonly RecordTimelineEntry $recordTimelineEntry,
    ) {}

    /**
     * @param  CallOutcome|null  $outcome  Null when the customer's phone never rang, because the user did not pick up their own
     * @param  int|null  $seconds  How long they talked
     */
    public function handle(PhoneCall $call, ?CallOutcome $outcome, ?int $seconds = null): void
    {
        DB::transaction(function () use ($call, $outcome, $seconds): void {
            $call = PhoneCall::query()->lockForUpdate()->find($call->id);

            if ($call === null || $call->ended_at !== null) {
                return;
            }

            $call->fill(['outcome' => $outcome, 'seconds' => $seconds, 'ended_at' => CarbonImmutable::now()]);

            if ($call->direction === CallDirection::Outbound) {
                $call->save();
                $this->log($call, $call->contact, $call->context, $call->phone);

                return;
            }

            $contact = $this->contacts->byPhone($call->phone);
            $record = $contact === null ? null : ($this->targets->openRecordsOf([$contact->id])[0] ?? null);
            $call->contact()->associate($contact);
            $call->context()->associate($record);
            $call->save();

            if ($outcome !== CallOutcome::Connected) {
                $this->recordMissed($call, $contact, $record);

                return;
            }

            $this->log($call, $contact, $record ?? $contact, $call->phone);
        });
    }

    private function log(PhoneCall $call, ?Contact $contact, ?Model $record, string $phone): void
    {
        $outcome = $call->outcome;

        if ($contact === null || $record === null || $outcome === null) {
            return;
        }

        $minutes = $outcome === CallOutcome::Connected ? max(1, (int) round(($call->seconds ?? 0) / 60)) : null;
        $replace = ['direction' => $call->direction->label(), 'outcome' => $outcome->label(), 'minutes' => $minutes];

        $this->recordTimelineEntry->handle(new TimelineEntry(
            type: ManualEntryRules::CALL,
            subject: $record,
            summary: $minutes === null ? __(':direction call: :outcome', $replace) : __(':direction call: :outcome (:minutes min)', $replace),
            context: $record,
            contactId: $contact->id,
            actor: $call->user,
            properties: ['direction' => $call->direction->value, 'outcome' => $outcome->value, 'duration_minutes' => $minutes, 'phone' => $phone],
            occurredAt: $call->started_at,
        ));
    }

    private function recordMissed(PhoneCall $call, ?Contact $contact, ?Model $record): void
    {
        if ($contact !== null) {
            $this->recordTimelineEntry->handle(new TimelineEntry(
                type: self::MISSED,
                subject: $record ?? $contact,
                summary: __('Missed call from :phone', ['phone' => $call->phone]),
                context: $record ?? $contact,
                contactId: $contact->id,
                occurredAt: $call->started_at,
            ));
        }

        DB::afterCommit(fn () => CustomerCallMissed::dispatch($call->id));
    }
}
