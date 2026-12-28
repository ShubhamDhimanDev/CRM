<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Automation\Contracts\Clock;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Scheduling\Data\Settings\JobSheetSettings;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\BookingChecklistItem;
use App\Modules\Scheduling\Models\BookingPhoto;

/**
 * What was recorded on a job and what is still asked for (DES-0022).
 */
class JobSheet
{
    public function __construct(
        private readonly Settings $settings,
        private readonly JobChecklist $checklist,
    ) {}

    /**
     * Whether the job is still to be done and its day has come.
     */
    public function hasBegun(Booking $booking): bool
    {
        $clock = Clock::fromSettings($this->settings);

        return $booking->status === BookingStatus::Scheduled && $clock->localDate($clock->now()) >= $booking->local_date;
    }

    /**
     * What the settings ask for before the job is done, in words.
     *
     * @return list<string>
     */
    public function missing(Booking $booking): array
    {
        $asked = $this->settings->get(JobSheetSettings::class);

        return array_values(array_filter([
            $asked->asks_checklist && array_any($this->checklist->of($booking), fn (BookingChecklistItem $item): bool => $item->done_at === null) ? (string) __('the whole checklist') : null,
            $asked->asks_photo && ! $booking->photos()->exists() ? (string) __('a photo') : null,
            $asked->asks_signature && $booking->signature_path === null ? (string) __('the signature of the customer') : null,
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    public function page(Booking $booking): array
    {
        return [
            'checklist' => array_map(fn (BookingChecklistItem $item): array => [
                'label' => $item->label,
                'doneAt' => $item->done_at?->toIso8601String(),
                'doneBy' => $item->doer?->name,
            ], $this->checklist->of($booking)),
            'photos' => array_values($booking->photos()->with('uploader:id,name')->orderBy('id')->get()->map(fn (BookingPhoto $photo): array => [
                'id' => $photo->id,
                'width' => $photo->width,
                'height' => $photo->height,
                'addedAt' => $photo->created_at?->toIso8601String(),
                'addedBy' => $photo->uploader?->name,
            ])->all()),
            'photosMax' => Booking::PHOTOS_MAX,
            'signature' => $booking->signature_path === null ? null : [
                'name' => $booking->signed_by_name,
                'statement' => $booking->signature_statement,
                'signedAt' => $booking->signed_at?->toIso8601String(),
            ],
            'statement' => $this->settings->get(JobSheetSettings::class)->signature_statement,
            'missing' => $booking->status === BookingStatus::Scheduled ? $this->missing($booking) : [],
        ];
    }
}
