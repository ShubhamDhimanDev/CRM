<?php

namespace App\Modules\Scheduling\Jobs;

use App\Models\User;
use App\Modules\Activities\Actions\CreateTask;
use App\Modules\Activities\Data\Settings\TaskTypesSettings;
use App\Modules\Activities\Data\TaskData;
use App\Modules\Activities\Data\TaskOrigin;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Scheduling\Data\DueServices;
use App\Modules\Scheduling\Models\ServiceReminder;
use App\Modules\Scheduling\Queries\BookingTimes;
use App\Modules\Scheduling\Queries\ServiceDays;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Asks the owner of a contact, else of the last job, to call about a service
 * that was not booked (DES-0028). Nobody is asked while neither is active.
 */
class PlanServiceCall implements ShouldQueue
{
    use Queueable;

    private const string ORIGIN = 'scheduling.service_calls';

    private const string TYPE = 'call';

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [30, 300];

    public function __construct(public int $contactId)
    {
        $this->onQueue(QueueName::Automation->value);
    }

    public function handle(ServiceDays $serviceDays, Settings $settings, BookingTimes $times, CreateTask $createTask): void
    {
        DB::transaction(function () use ($serviceDays, $settings, $times, $createTask): void {
            $contact = Contact::query()->lockForUpdate()->find($this->contactId);
            $services = $contact === null ? null : $serviceDays->toCallAbout($contact);
            $ownerId = $contact === null || $services === null ? null : $this->ownerId($contact, $services);

            if ($contact === null || $services === null || $ownerId === null) {
                return;
            }

            $clock = Clock::fromSettings($settings);
            $today = $clock->localDate($clock->now());
            $first = $services->first();
            $types = array_column($settings->get(TaskTypesSettings::class)->options(), 'key');
            $names = $services->names(3);

            $createTask->handle(null, new TaskData(
                title: Str::limit($names === null ? __('Call about the next service') : __('Call about the next service: :vehicles', ['vehicles' => $names]), 250),
                type: in_array(self::TYPE, $types, true) ? self::TYPE : ($types[0] ?? 'other'),
                ownerId: $ownerId,
                description: __('It was due on :day and no job is booked.', ['day' => $times->day($first->due_on)]),
                dueAt: $clock->atLocalTime($clock->isBusinessDay($today) ? $today : $clock->addBusinessDays($today, 1), '12:00'),
                contextType: $contact->getMorphClass(),
                contextId: $contact->id,
            ), new TaskOrigin(self::ORIGIN, "{$first->id}:{$first->due_on}"));

            foreach ($services->reminders as $reminder) {
                $reminder->fill(['call_planned_at' => now()])->save();
            }
        }, attempts: 3);
    }

    private function ownerId(Contact $contact, DueServices $services): ?int
    {
        $last = array_find($services->reminders, fn (ServiceReminder $reminder): bool => $reminder->booking !== null)?->booking;

        foreach ([$contact->owner_id, $last?->owner_id] as $id) {
            if ($id !== null && User::query()->whereKey($id)->whereNull('deactivated_at')->exists()) {
                return $id;
            }
        }

        return null;
    }
}
