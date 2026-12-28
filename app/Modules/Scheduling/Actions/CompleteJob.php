<?php

namespace App\Modules\Scheduling\Actions;

use App\Models\User;
use App\Modules\Automation\Actions\CancelScheduledActions;
use App\Modules\Pipelines\Actions\AdvanceDealToPurpose;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Events\JobCompleted;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\Technician;
use App\Modules\Scheduling\Queries\JobChecklist;
use App\Modules\Scheduling\Queries\JobSheet;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Marks a booked job done, from its day on (DES-0010 B8), and moves the deal
 * to the stage with the purpose `scheduling.job_completed`. `JobCompleted` is
 * dispatched after commit. A second call changes nothing. When something the
 * settings ask for is missing, such as a photo, the note has to say why
 * (DES-0022). The caller authorises `complete` on the booking.
 */
class CompleteJob
{
    public const string STAGE_PURPOSE = 'scheduling.job_completed';

    public const int NOTE_MAX = 5000;

    public function __construct(
        private readonly JobSheet $jobSheet,
        private readonly JobChecklist $checklist,
        private readonly AdvanceDealToPurpose $advanceDealToPurpose,
        private readonly CancelScheduledActions $cancelScheduledActions,
        private readonly BookingTimeline $timeline,
    ) {}

    /**
     * @throws ValidationException keyed `booking` or `note`
     */
    public function handle(?User $actor, Booking $booking, ?string $note): Booking
    {
        return DB::transaction(function () use ($actor, $booking, $note): Booking {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);

            if ($booking->status === BookingStatus::Completed) {
                return $booking;
            }

            $booking->assertScheduled();

            if (! $this->jobSheet->hasBegun($booking)) {
                throw ValidationException::withMessages(['booking' => __('A job can be completed from its day on.')]);
            }

            $missing = $this->jobSheet->missing($booking);

            if ($missing !== [] && $note === null) {
                throw ValidationException::withMessages(['note' => __('Still missing: :things. Add it, or write here why it is missing.', ['things' => implode(', ', $missing)])]);
            }

            foreach ($this->checklist->of($booking) as $item) {
                $item->save();
            }

            $booking->fill([
                'status' => BookingStatus::Completed,
                // The usual vehicle of the technician can be another one later.
                'vehicle_id' => $booking->vehicle_id ?? Technician::query()->where('user_id', $booking->technician_id)->value('vehicle_id'),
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
