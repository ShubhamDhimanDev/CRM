<?php

namespace App\Modules\Scheduling\Actions;

use App\Models\User;
use App\Modules\Automation\Actions\ReplanScheduledActions;
use App\Modules\Scheduling\Automation\BookingCreatedTrigger;
use App\Modules\Scheduling\Data\BookingSlot;
use App\Modules\Scheduling\Events\BookingRescheduled;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Queries\BookingTimes;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gives a booking another time, technician or both (DES-0010 "reschedule")
 * and plans its reminders again (B7). `BookingRescheduled` is dispatched
 * after commit. A move to where it is already changes nothing. The caller
 * authorises `update` on the booking.
 */
class RescheduleBooking
{
    public function __construct(
        private readonly ReserveSlot $reserveSlot,
        private readonly ReplanScheduledActions $replanScheduledActions,
        private readonly BookingTimes $times,
        private readonly BookingTimeline $timeline,
    ) {}

    /**
     * @throws ValidationException keyed `booking`, `technician_id`, `window` or `windows`
     */
    public function handle(?User $actor, Booking $booking, BookingSlot $slot): Booking
    {
        return DB::transaction(function () use ($actor, $booking, $slot): Booking {
            $seenTechnicianId = $booking->technician_id;
            $times = $this->reserveSlot->handle($slot, $seenTechnicianId, $booking->id);
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $booking->assertScheduled();

            if ($booking->technician_id !== $seenTechnicianId) {
                throw ValidationException::withMessages(['booking' => __('Somebody else moved this job meanwhile. Load the page again.')]);
            }

            $oldStartsAt = $booking->starts_at;
            $timeChanged = ! $times['starts_at']->equalTo($booking->starts_at) || ! $times['ends_at']->equalTo($booking->ends_at);

            if (! $timeChanged && $slot->technicianId === $booking->technician_id) {
                return $booking;
            }

            // A vehicle was chosen for the technician who had the job.
            $vehicleId = $slot->technicianId === $booking->technician_id ? $booking->vehicle_id : null;
            $before = $this->times->of($booking);
            $booking->fill([
                ...$times,
                'technician_id' => $slot->technicianId,
                'vehicle_id' => $vehicleId,
                'local_date' => $slot->date,
                // Whoever goes there now sets off again.
                'on_the_way_at' => null,
                'arrives_at' => null,
                'reschedule_count' => $booking->reschedule_count + 1,
            ])->save();

            $this->timeline->rescheduled($booking->unsetRelation('technician'), $before, $actor);
            $this->replanScheduledActions->handle($booking, BookingCreatedTrigger::KEY);

            DB::afterCommit(fn () => BookingRescheduled::dispatch($booking->id, $oldStartsAt, $seenTechnicianId, $booking->reschedule_count, $timeChanged, $actor?->id));

            return $booking;
        }, attempts: 3);
    }
}
