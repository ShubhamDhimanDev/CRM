<?php

namespace App\Modules\Scheduling\Policies;

use App\Models\User;
use App\Modules\Platform\Contracts\RecordVisibility;
use App\Modules\Scheduling\Models\Booking;

/**
 * Record checks for bookings (ADR-0009, DES-0010 "Visibility and
 * permissions"): each scoped permission at the user's scope. Whether the
 * status allows a change is up to the Actions.
 */
class BookingPolicy
{
    public function __construct(private readonly RecordVisibility $visibility) {}

    public function view(User $user, Booking $booking): bool
    {
        return $this->visibility->allows($user, Booking::VIEW_PERMISSION, $booking);
    }

    public function update(User $user, Booking $booking): bool
    {
        return $this->visibility->allows($user, Booking::UPDATE_PERMISSION, $booking);
    }

    public function complete(User $user, Booking $booking): bool
    {
        return $this->visibility->allows($user, Booking::COMPLETE_PERMISSION, $booking);
    }
}
