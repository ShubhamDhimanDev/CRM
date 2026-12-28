<?php

namespace App\Modules\Scheduling\Access;

use App\Modules\Contacts\Contracts\ContactErasureParticipant;
use App\Modules\Contacts\Data\ErasedRecords;
use App\Modules\Contacts\Data\RecordLink;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Data\RecordIds;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\BookingPhoto;
use Carbon\CarbonImmutable;

/**
 * Takes address, notes, photos and the signature out of the jobs of an erased
 * contact (DES-0013, DES-0022). Date, technician, checklist and state stay.
 */
class BookingsOfErasedContact implements ContactErasureParticipant
{
    public function label(): string
    {
        return __('Booked jobs');
    }

    public function count(Contact $contact): int
    {
        return Booking::query()->where('contact_id', $contact->id)->count();
    }

    public function refusals(Contact $contact): array
    {
        return array_values(Booking::query()
            ->where('contact_id', $contact->id)
            ->where('status', BookingStatus::Scheduled)
            ->where('ends_at', '>', now())
            ->orderBy('starts_at')
            ->get()
            ->map(fn (Booking $booking): RecordLink => new RecordLink(
                __('A job is planned. Cancel it, or wait until it is done.'),
                $booking,
                CarbonImmutable::parse($booking->local_date)->translatedFormat('j M Y'),
                route('scheduling.bookings.show', $booking, absolute: false),
            ))
            ->all());
    }

    public function kept(Contact $contact): array
    {
        return [];
    }

    public function erase(Contact $contact): ErasedRecords
    {
        $ids = Booking::query()->where('contact_id', $contact->id)->get(['id'])->map(fn (Booking $booking): int => $booking->id)->values()->all();

        $files = [];
        $photos = [];

        foreach (array_chunk($ids, RecordIds::CHUNK) as $chunk) {
            $files = [...$files, ...Booking::query()->whereKey($chunk)->whereNotNull('signature_path')->pluck('signature_path')->all()];

            foreach (BookingPhoto::query()->whereIn('booking_id', $chunk)->get(['id', 'path', 'thumbnail_path']) as $photo) {
                $photos[] = $photo->id;
                array_push($files, $photo->path, $photo->thumbnail_path);
            }

            BookingPhoto::query()->whereIn('booking_id', $chunk)->toBase()->delete();
            Booking::query()->whereKey($chunk)->toBase()->update([
                ...array_fill_keys(['address_line1', 'address_line2', 'locality', 'postcode', 'notes', 'completion_note', 'cancel_reason', 'signature_path', 'signed_by_name', 'signature_statement', 'signed_at'], null),
                'updated_at' => now(),
            ]);
        }

        return new ErasedRecords(
            erased: (new RecordIds)->add(Booking::ALIAS, $ids)->add(BookingPhoto::ALIAS, $photos),
            files: array_values($files),
        );
    }
}
