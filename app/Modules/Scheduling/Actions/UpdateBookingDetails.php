<?php

namespace App\Modules\Scheduling\Actions;

use App\Modules\Scheduling\Data\BookingDetails;
use App\Modules\Scheduling\Models\Booking;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes the address and the notes of a booking that is still to be done.
 * The caller authorises `update` on the booking.
 */
class UpdateBookingDetails
{
    /**
     * @throws ValidationException keyed `booking`
     */
    public function handle(Booking $booking, BookingDetails $details): Booking
    {
        return DB::transaction(function () use ($booking, $details): Booking {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $booking->assertScheduled();
            $booking->fill($details->columns())->save();

            return $booking;
        });
    }
}
