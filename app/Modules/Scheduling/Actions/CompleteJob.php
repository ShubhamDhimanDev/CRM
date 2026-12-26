<?php

namespace App\Modules\Scheduling\Actions;

use App\Models\User;
use App\Modules\Automation\Actions\CancelScheduledActions;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Pipelines\Actions\AdvanceDealToPurpose;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Events\JobCompleted;
use App\Modules\Scheduling\Models\Booking;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Marks a booked job done, from its day on (DES-0010 B8), and moves the deal
 * to the stage with the purpose `scheduling.job_completed`. `JobCompleted` is
 * dispatched after commit. A second call changes nothing. The caller
 * authorises `complete` on the booking.
 */
class CompleteJob
{
    public const string STAGE_PURPOSE = 'scheduling.job_completed';

    public const int NOTE_MAX = 5000;

    public function __construct(
        private readonly Settings $settings,
        private readonly AdvanceDealToPurpose $advanceDealToPurpose,
        private readonly CancelScheduledActions $cancelScheduledActions,
        private readonly BookingTimeline $timeline,
    ) {}

    /**
     * @throws ValidationException keyed `booking`
     */
    public function handle(?User $actor, Booking $booking, ?string $note): Booking
    {
        return DB::transaction(function () use ($actor, $booking, $note): Booking {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);

            if ($booking->status === BookingStatus::Completed) {
                return $booking;
            }

            $booking->assertScheduled();
            $clock = Clock::fromSettings($this->settings);

            if ($clock->localDate($clock->now()) < $booking->local_date) {
                throw ValidationException::withMessages(['booking' => __('A job can be completed from its day on.')]);
            }

            $booking->fill([
                'status' => BookingStatus::Completed,
                'completed_at' => now(),
                'completed_by' => $actor?->id,
                'completion_note' => $note,
            ])->save();

            $this->cancelScheduledActions->handle($booking);
            $this->timeline->completed($booking, $actor);

            if (! $booking->deal->trashed()) {
                $this->advanceDealToPurpose->handle($booking->deal, self::STAGE_PURPOSE);
            }

            DB::afterCommit(fn () => JobCompleted::dispatch($booking->id, $booking->deal_id, $actor?->id));

            return $booking;
        }, attempts: 3);
    }
}
