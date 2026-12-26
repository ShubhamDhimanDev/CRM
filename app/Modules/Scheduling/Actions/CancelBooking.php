<?php

namespace App\Modules\Scheduling\Actions;

use App\Models\User;
use App\Modules\Automation\Actions\CancelScheduledActions;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Events\BookingCancelled;
use App\Modules\Scheduling\Models\Booking;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancels a booking and its reminders (DES-0010 "cancel"); the deal stays in
 * its stage. `BookingCancelled` is dispatched after commit. The caller
 * authorises `update` on the booking.
 */
class CancelBooking
{
    public const int REASON_MAX = 255;

    public function __construct(
        private readonly CancelScheduledActions $cancelScheduledActions,
        private readonly BookingTimeline $timeline,
    ) {}

    /**
     * @param  string|null  $reason  Free text, or `Booking::DEAL_LOST` or `Booking::DEAL_DELETED`
     *
     * @throws ValidationException keyed `booking`
     */
    public function handle(?User $actor, Booking $booking, ?string $reason): Booking
    {
        return DB::transaction(function () use ($actor, $booking, $reason): Booking {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $booking->assertScheduled();
            $booking->fill([
                'status' => BookingStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by' => $actor?->id,
                'cancel_reason' => $reason,
            ])->save();

            $this->cancelScheduledActions->handle($booking);
            $this->timeline->cancelled($booking, $actor);

            DB::afterCommit(fn () => BookingCancelled::dispatch($booking->id, $actor?->id));

            return $booking;
        });
    }
}
