<?php

namespace App\Modules\Scheduling\Access;

use App\Models\User;
use App\Modules\Contacts\Contracts\ContactMergeParticipant;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Scheduling\Models\Booking;

/**
 * Gives the bookings of a merged contact to the survivor (DES-0010 "Events
 * and listeners").
 */
class BookingsOfMergedContact implements ContactMergeParticipant
{
    public function label(): string
    {
        return __('Booked jobs');
    }

    public function count(Contact $contact): int
    {
        return Booking::query()->where('contact_id', $contact->id)->count();
    }

    public function move(Contact $merged, Contact $survivor, ?User $actor): void
    {
        Booking::query()->where('contact_id', $merged->id)->toBase()->update(['contact_id' => $survivor->id]);
    }
}
