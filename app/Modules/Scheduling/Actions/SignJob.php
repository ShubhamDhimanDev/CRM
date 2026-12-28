<?php

namespace App\Modules\Scheduling\Actions;

use App\Modules\Platform\Actions\DeleteDocuments;
use App\Modules\Platform\Actions\StoreDocument;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Scheduling\Data\Settings\JobSheetSettings;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Queries\JobSheet;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Keeps the signature of the customer with the sentence they signed
 * (DES-0022), from the day of the job on. Signing again replaces it until the
 * job is done. The caller validates the file and authorises `complete` on the
 * booking.
 */
class SignJob
{
    public function __construct(
        private readonly Settings $settings,
        private readonly StoreJobImage $storeJobImage,
        private readonly JobSheet $jobSheet,
        private readonly DeleteDocuments $deleteDocuments,
    ) {}

    /**
     * @throws ValidationException keyed `booking` or `file`
     */
    public function handle(Booking $booking, string $name, UploadedFile $file): Booking
    {
        $booking->assertScheduled();
        $path = $this->storeJobImage->signature($booking->id, $file);

        try {
            return DB::transaction(function () use ($booking, $name, $path): Booking {
                $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
                $booking->assertScheduled();

                if (! $this->jobSheet->hasBegun($booking)) {
                    throw ValidationException::withMessages(['booking' => __('A job can be signed from its day on.')]);
                }

                $previous = $booking->signature_path;
                $booking->fill([
                    'signature_path' => $path,
                    'signed_by_name' => $name,
                    'signature_statement' => $this->settings->get(JobSheetSettings::class)->signature_statement,
                    'signed_at' => now(),
                ])->save();

                if ($previous !== null) {
                    $this->deleteDocuments->handle([$previous]);
                }

                return $booking;
            });
        } catch (Throwable $exception) {
            Storage::disk(StoreDocument::DISK)->delete($path);

            throw $exception;
        }
    }
}
