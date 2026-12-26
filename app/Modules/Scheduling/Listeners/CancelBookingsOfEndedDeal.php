<?php

namespace App\Modules\Scheduling\Listeners;

use App\Modules\Pipelines\Events\DealDeleted;
use App\Modules\Pipelines\Events\DealLost;
use App\Modules\Scheduling\Actions\CancelBooking;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Models\Booking;
use Illuminate\Validation\ValidationException;

/**
 * Cancels the booked jobs of a lost or deleted deal (DES-0010 "Booking
 * lifecycle"), so nobody drives to the customer.
 */
class CancelBookingsOfEndedDeal
{
    public function __construct(private readonly CancelBooking $cancelBooking) {}

    public function handle(DealLost|DealDeleted $event): void
    {
        $bookings = Booking::query()
            ->where('deal_id', $event->dealId)
            ->where('status', BookingStatus::Scheduled)
            ->orderBy('id')
            ->get();

        foreach ($bookings as $booking) {
            try {
                $this->cancelBooking->handle(null, $booking, $event instanceof DealLost ? Booking::DEAL_LOST : Booking::DEAL_DELETED);
            } catch (ValidationException) {
                // Completed or cancelled meanwhile; there is nothing left to do.
            }
        }
    }
}
