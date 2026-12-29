<?php

namespace App\Modules\Scheduling\Actions;

use App\Models\User;
use App\Modules\Activities\Actions\RecordTimelineEntry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Activities\Models\Activity;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Queries\BookingTimes;

/**
 * The entries Scheduling writes on the timeline of the deal (DES-0010). Call
 * them inside the transaction that makes the change.
 */
class BookingTimeline
{
    public const string BOOKED = 'scheduling.booked';

    public const string RESCHEDULED = 'scheduling.rescheduled';

    public const string CANCELLED = 'scheduling.cancelled';

    public const string ON_THE_WAY = 'scheduling.on_the_way';

    public const string COMPLETED = 'scheduling.job_completed';

    public function __construct(
        private readonly RecordTimelineEntry $recordTimelineEntry,
        private readonly BookingTimes $times,
    ) {}

    public function booked(Booking $booking, ?User $actor): Activity
    {
        return $this->record($booking, self::BOOKED, __('Job booked for :time with :technician', $this->words($booking)), $actor);
    }

    /**
     * @param  string  $before  When the job was before, as text
     */
    public function rescheduled(Booking $booking, string $before, ?User $actor): Activity
    {
        return $this->record($booking, self::RESCHEDULED, __('Job moved from :before to :time with :technician', ['before' => $before, ...$this->words($booking)]), $actor);
    }

    /**
     * @param  string  $before  Who had the job
     */
    public function givenTo(Booking $booking, string $before, ?User $actor): Activity
    {
        return $this->record($booking, self::RESCHEDULED, __('Job on :time given from :before to :technician', ['before' => $before, ...$this->words($booking)]), $actor);
    }

    public function cancelled(Booking $booking, ?User $actor): Activity
    {
        return $this->record($booking, self::CANCELLED, __('Job on :time with :technician cancelled', $this->words($booking)), $actor, $booking->cancelReasonText());
    }

    public function onTheWay(Booking $booking, ?User $actor): Activity
    {
        $words = $this->words($booking);

        return $this->record($booking, self::ON_THE_WAY, $booking->arrives_at === null
            ? __(':technician is on the way to the job on :time', $words)
            : __(':technician is on the way to the job on :time and expects to arrive at :arrival', [...$words, 'arrival' => $this->times->time($booking->arrives_at)]), $actor);
    }

    public function completed(Booking $booking, ?User $actor): Activity
    {
        return $this->record($booking, self::COMPLETED, __('Job on :time with :technician done', $this->words($booking)), $actor, $booking->completion_note);
    }

    /**
     * @return array{time: string, technician: string}
     */
    private function words(Booking $booking): array
    {
        return ['time' => $this->times->of($booking), 'technician' => $booking->technician->name];
    }

    private function record(Booking $booking, string $type, string $summary, ?User $actor, ?string $body = null): Activity
    {
        return $this->recordTimelineEntry->handle(new TimelineEntry(
            type: $type,
            subject: $booking,
            summary: $summary,
            context: $booking->deal,
            contactId: $booking->contact_id,
            actor: $actor,
            body: $body,
            properties: ['booking_id' => $booking->id, 'technician_id' => $booking->technician_id, 'starts_at' => $booking->starts_at->toIso8601String()],
        ));
    }
}
