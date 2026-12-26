<?php

namespace App\Modules\Scheduling\Access;

use App\Modules\Contacts\Contracts\ContactDeletionGuard;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Models\Booking;

/**
 * A contact with a job still to be done cannot be deleted.
 */
class ContactsWithBookings implements ContactDeletionGuard
{
    public function refusal(Contact $contact): ?string
    {
        $count = Booking::query()->where('contact_id', $contact->id)->where('status', BookingStatus::Scheduled)->count();

        return $count === 0 ? null : trans_choice('This contact still has :count booked job and cannot be deleted.|This contact still has :count booked jobs and cannot be deleted.', $count, ['count' => $count]);
    }
}
