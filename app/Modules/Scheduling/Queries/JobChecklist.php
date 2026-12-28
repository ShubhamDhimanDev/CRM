<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Platform\Contracts\Settings;
use App\Modules\Scheduling\Data\Settings\JobSheetSettings;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\BookingChecklistItem;

/**
 * The checklist of a job (DES-0022): the one of the settings while the job is
 * still to be done, so a change reaches jobs that are booked already, and
 * what was kept once it is done.
 */
class JobChecklist
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * In order. Items nobody ticked are not saved yet, unless the job is done.
     *
     * @return list<BookingChecklistItem>
     */
    public function of(Booking $booking): array
    {
        $saved = BookingChecklistItem::query()->where('booking_id', $booking->id)->with('doer:id,name')->orderBy('position')->orderBy('id')->get();

        if ($booking->status !== BookingStatus::Scheduled) {
            return array_values($saved->all());
        }

        // A plain collection, whose except() goes by these keys and not by ids.
        $byLabel = $saved->toBase()->keyBy('label');
        $labels = $this->settings->get(JobSheetSettings::class)->checklist;
        $items = array_map(
            fn (string $label, int $position): BookingChecklistItem => ($byLabel->get($label) ?? new BookingChecklistItem(['booking_id' => $booking->id, 'label' => $label]))->fill(['position' => $position]),
            $labels,
            array_keys($labels),
        );

        // Ticked before the item left the settings.
        foreach ($byLabel->except($labels) as $item) {
            $items[] = $item->fill(['position' => count($items)]);
        }

        return $items;
    }
}
