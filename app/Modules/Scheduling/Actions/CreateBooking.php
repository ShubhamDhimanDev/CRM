<?php

namespace App\Modules\Scheduling\Actions;

use App\Models\User;
use App\Modules\Pipelines\Actions\AdvanceDealToPurpose;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Scheduling\Data\BookingDetails;
use App\Modules\Scheduling\Data\BookingSlot;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Events\BookingCreated;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Queries\ServiceAddress;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Books a job for an open deal (DES-0010 "create") and moves the deal to the
 * stage with the purpose `scheduling.booked`. `BookingCreated` is dispatched
 * after commit; it sends the confirmation and plans the reminders. Locks are
 * taken in the order technician, deal. The caller authorises
 * `scheduling.booking.create` and seeing the deal.
 */
class CreateBooking
{
    public const string STAGE_PURPOSE = 'scheduling.booked';

    public function __construct(
        private readonly ReserveSlot $reserveSlot,
        private readonly ServiceAddress $serviceAddress,
        private readonly AdvanceDealToPurpose $advanceDealToPurpose,
        private readonly BookingTimeline $timeline,
    ) {}

    /**
     * @param  BookingDetails|null  $details  Null for the address the deal suggests, without notes
     *
     * @throws ValidationException keyed `deal`, `technician_id`, `window` or `windows`
     */
    public function handle(?User $actor, Deal $deal, BookingSlot $slot, ?BookingDetails $details = null): Booking
    {
        return DB::transaction(function () use ($actor, $deal, $slot, $details): Booking {
            $times = $this->reserveSlot->handle($slot);
            $deal = Deal::query()->lockForUpdate()->find($deal->id);

            if ($deal === null || $deal->status !== DealStatus::Open) {
                throw ValidationException::withMessages(['deal' => __('Jobs can only be booked while the deal is open.')]);
            }

            $booking = Booking::query()->create([
                ...$times,
                ...($details ?? $this->serviceAddress->of($deal))->columns(),
                'deal_id' => $deal->id,
                'contact_id' => $deal->contact_id,
                'technician_id' => $slot->technicianId,
                'owner_id' => $deal->owner_id,
                'team_id' => $deal->team_id,
                'status' => BookingStatus::Scheduled,
                'local_date' => $slot->date,
                'created_by' => $actor?->id,
            ]);

            $this->timeline->booked($booking, $actor);
            $this->advanceDealToPurpose->handle($deal, self::STAGE_PURPOSE);

            DB::afterCommit(fn () => BookingCreated::dispatch($booking->id, $actor?->id));

            return $booking;
        }, attempts: 3);
    }
}
