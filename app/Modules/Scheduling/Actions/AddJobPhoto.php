<?php

namespace App\Modules\Scheduling\Actions;

use App\Models\User;
use App\Modules\Platform\Actions\StoreDocument;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\BookingPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Adds a photo to a job that is still to be done (DES-0022). The caller
 * validates the file and authorises `complete` on the booking.
 */
class AddJobPhoto
{
    public function __construct(private readonly StoreJobImage $storeJobImage) {}

    /**
     * @throws ValidationException keyed `booking` or `file`
     */
    public function handle(User $actor, Booking $booking, UploadedFile $file): BookingPhoto
    {
        $booking->assertScheduled();
        $stored = $this->storeJobImage->photo($booking->id, $file);

        try {
            return DB::transaction(function () use ($actor, $booking, $stored): BookingPhoto {
                $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
                $booking->assertScheduled();

                if ($booking->photos()->count() >= Booking::PHOTOS_MAX) {
                    throw ValidationException::withMessages(['file' => __('A job can have at most :max photos.', ['max' => Booking::PHOTOS_MAX])]);
                }

                return BookingPhoto::query()->create([...$stored, 'booking_id' => $booking->id, 'uploaded_by' => $actor->id]);
            });
        } catch (Throwable $exception) {
            Storage::disk(StoreDocument::DISK)->delete([$stored['path'], $stored['thumbnail_path']]);

            throw $exception;
        }
    }
}
