<?php

namespace App\Modules\Scheduling\Actions;

use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Scheduling\Data\ServicedVehicle;
use App\Modules\Scheduling\Data\Settings\ServiceRemindersSettings;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Enums\ServiceReminderStatus;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\ServiceReminder;
use App\Modules\Scheduling\Queries\VehiclesOfDeal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * After a job: what was planned for its vehicles is done, and the next
 * service of each is planned when the settings say so (DES-0028). A second
 * call for the same job changes nothing.
 */
class PlanNextService
{
    public function __construct(
        private readonly Settings $settings,
        private readonly VehiclesOfDeal $vehicles,
    ) {}

    public function handle(Booking $booking): void
    {
        DB::transaction(function () use ($booking): void {
            $contact = Contact::query()->lockForUpdate()->find($booking->contact_id);

            if ($contact === null || $booking->status !== BookingStatus::Completed || ServiceReminder::query()->where('booking_id', $booking->id)->exists()) {
                return;
            }

            $settings = $this->settings->get(ServiceRemindersSettings::class);

            foreach ($this->vehicles->handle($booking->deal) as $vehicle) {
                // A later job was marked done before this one.
                if ($this->closeEarlier($booking, $contact, $vehicle) || ! $settings->enabled || $vehicle->asset?->archived_at !== null) {
                    continue;
                }

                ServiceReminder::query()->create([
                    'contact_id' => $contact->id,
                    'company_asset_id' => $vehicle->asset?->id,
                    'booking_id' => $booking->id,
                    'vehicle_key' => $vehicle->key,
                    'label' => $vehicle->label,
                    'serviced_on' => $booking->local_date,
                    'due_on' => CarbonImmutable::parse($booking->local_date, 'UTC')->addMonthsNoOverflow($settings->months)->toDateString(),
                    'status' => ServiceReminderStatus::Open,
                ]);
            }
        }, attempts: 3);
    }

    /**
     * @return bool Whether a later job has planned the next service already
     */
    private function closeEarlier(Booking $booking, Contact $contact, ServicedVehicle $vehicle): bool
    {
        $reminders = ServiceReminder::query()
            ->where('status', ServiceReminderStatus::Open)
            // The other vehicles of the same job have been planned just now.
            ->where(fn (Builder $query): Builder => $query->whereNull('booking_id')->orWhere('booking_id', '!=', $booking->id))
            ->when(
                $vehicle->asset !== null,
                fn (Builder $query): Builder => $query->where('company_asset_id', $vehicle->asset?->id),
                fn (Builder $query): Builder => $query->where('contact_id', $contact->id),
            )
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->filter($vehicle->isOf(...));

        $hasLater = false;

        foreach ($reminders as $reminder) {
            if ($reminder->serviced_on !== null && $reminder->serviced_on > $booking->local_date) {
                $hasLater = true;

                continue;
            }

            $reminder->fill(['status' => ServiceReminderStatus::Done, 'closed_at' => now(), 'closed_by' => $booking->completed_by])->save();
        }

        return $hasLater;
    }
}
