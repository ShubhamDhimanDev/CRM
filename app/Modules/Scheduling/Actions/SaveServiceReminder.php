<?php

namespace App\Modules\Scheduling\Actions;

use App\Models\User;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Scheduling\Data\ServicedVehicle;
use App\Modules\Scheduling\Enums\ServiceReminderStatus;
use App\Modules\Scheduling\Models\ServiceReminder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enters when something of a customer is due for service, or moves that day
 * (DES-0028). A moved one is reminded of again. The caller authorises
 * `update` on the contact.
 */
class SaveServiceReminder
{
    public const int VEHICLE_MAX = 150;

    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  int|null  $assetId  One of the assets of the contact's company, or null with a `$vehicle` in words
     *
     * @throws ValidationException keyed `company_asset_id`, `vehicle` or `due_on`
     */
    public function add(User $actor, Contact $contact, ?int $assetId, ?string $vehicle, string $dueOn): ServiceReminder
    {
        $this->ensureToCome($dueOn);
        $vehicle = trim((string) $vehicle);

        if ($assetId === null && ServicedVehicle::keyOf($vehicle) === null) {
            throw ValidationException::withMessages(['vehicle' => __('Say what is due for service.')]);
        }

        return DB::transaction(function () use ($actor, $contact, $assetId, $vehicle, $dueOn): ServiceReminder {
            $contact = Contact::query()->lockForUpdate()->findOrFail($contact->id);
            $asset = $assetId === null ? null : Company::ofContact($contact->id)?->assets()->whereNull('archived_at')->find($assetId);

            if ($assetId !== null && $asset === null) {
                throw ValidationException::withMessages(['company_asset_id' => __('Choose one from the list.')]);
            }

            $key = $asset === null ? ServicedVehicle::keyOf($vehicle) : null;
            $isPlanned = ServiceReminder::query()
                ->where('status', ServiceReminderStatus::Open)
                ->where($asset === null ? ['contact_id' => $contact->id, 'vehicle_key' => $key] : ['company_asset_id' => $asset->id])
                ->exists();

            if ($isPlanned) {
                throw ValidationException::withMessages([$asset === null ? 'vehicle' : 'company_asset_id' => __('Its next service is planned already. Change that date instead.')]);
            }

            return ServiceReminder::query()->create([
                'contact_id' => $contact->id,
                'company_asset_id' => $asset?->id,
                'vehicle_key' => $key,
                'label' => $asset === null ? $vehicle : null,
                'due_on' => $dueOn,
                'status' => ServiceReminderStatus::Open,
                'created_by' => $actor->id,
            ]);
        });
    }

    /**
     * @throws ValidationException keyed `due_on` or `reminder`
     */
    public function move(ServiceReminder $reminder, string $dueOn): ServiceReminder
    {
        return DB::transaction(function () use ($reminder, $dueOn): ServiceReminder {
            $reminder = self::lockOpen($reminder);

            if ($reminder->due_on !== $dueOn) {
                $this->ensureToCome($dueOn);
                $reminder->fill(['due_on' => $dueOn, 'reminded_at' => null, 'call_planned_at' => null])->save();
            }

            return $reminder;
        });
    }

    /**
     * The contact comes first, as in every action that locks both.
     *
     * @throws ValidationException keyed `reminder`
     */
    public static function lockOpen(ServiceReminder $reminder): ServiceReminder
    {
        Contact::withTrashed()->lockForUpdate()->findOrFail($reminder->contact_id);
        $reminder = ServiceReminder::query()->lockForUpdate()->findOrFail($reminder->id);

        return $reminder->status === ServiceReminderStatus::Open
            ? $reminder
            : throw ValidationException::withMessages(['reminder' => __('This reminder was closed meanwhile.')]);
    }

    /**
     * @throws ValidationException keyed `due_on`
     */
    private function ensureToCome(string $dueOn): void
    {
        $clock = Clock::fromSettings($this->settings);

        if ($dueOn <= $clock->localDate($clock->now())) {
            throw ValidationException::withMessages(['due_on' => __('Choose a day after today.')]);
        }
    }
}
