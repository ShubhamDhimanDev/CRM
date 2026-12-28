<?php

namespace App\Modules\Scheduling\Actions;

use App\Modules\Platform\Actions\DeleteDocuments;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\BookingPhoto;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a photo of a job that is still to be done, with its files. The
 * caller authorises `complete` on the booking.
 */
class DeleteJobPhoto
{
    public function __construct(private readonly DeleteDocuments $deleteDocuments) {}

    /**
     * @throws ValidationException keyed `booking`
     */
    public function handle(BookingPhoto $photo): void
    {
        DB::transaction(function () use ($photo): void {
            Booking::query()->lockForUpdate()->findOrFail($photo->booking_id)->assertScheduled();
            $photo->delete();
            $this->deleteDocuments->handle([$photo->path, $photo->thumbnail_path]);
        });
    }
}
