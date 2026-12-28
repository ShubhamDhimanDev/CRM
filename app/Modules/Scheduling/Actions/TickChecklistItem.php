<?php

namespace App\Modules\Scheduling\Actions;

use App\Models\User;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\BookingChecklistItem;
use App\Modules\Scheduling\Queries\JobChecklist;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ticks an item of a job's checklist, or takes the tick away (DES-0022). The
 * first tick keeps its time and name. The caller authorises `complete` on the
 * booking.
 */
class TickChecklistItem
{
    public function __construct(private readonly JobChecklist $checklist) {}

    /**
     * @throws ValidationException keyed `booking` or `label`
     */
    public function handle(User $actor, Booking $booking, string $label, bool $isDone): void
    {
        DB::transaction(function () use ($actor, $booking, $label, $isDone): void {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $booking->assertScheduled();
            $item = array_find($this->checklist->of($booking), fn (BookingChecklistItem $item): bool => $item->label === $label);

            if ($item === null) {
                throw ValidationException::withMessages(['label' => __('The checklist changed meanwhile. Load the page again.')]);
            }

            if ($isDone && $item->done_at === null) {
                $item->fill(['done_at' => now(), 'done_by' => $actor->id])->save();
            } elseif (! $isDone && $item->exists) {
                $item->delete();
            }
        }, attempts: 3);
    }
}
