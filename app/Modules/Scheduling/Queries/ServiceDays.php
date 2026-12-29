<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Automation\Contracts\Clock;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Scheduling\Data\DueServices;
use App\Modules\Scheduling\Data\Settings\ServiceRemindersSettings;
use App\Modules\Scheduling\Models\ServiceReminder;
use Illuminate\Database\Eloquent\Builder;

/**
 * The service reminders an email or a call is due for today (DES-0028). One
 * that could not go out, for example while a job was booked, is tried again
 * every day for 30 days.
 */
class ServiceDays
{
    private const int LATE_DAYS = 30;

    /**
     * What is due soon after goes into the same email, so that a fleet gets
     * one email and not one for each vehicle.
     */
    private const int TOGETHER_DAYS = 14;

    public function __construct(
        private readonly Settings $settings,
        private readonly BookedServices $bookedServices,
    ) {}

    /**
     * @return list<int>
     */
    public function contactsToRemind(): array
    {
        return $this->contactIds($this->toRemind());
    }

    /**
     * @return list<int>
     */
    public function contactsToCall(): array
    {
        return $this->contactIds($this->toCall());
    }

    /**
     * Null when there is nothing to write to the contact about today.
     */
    public function toRemindOf(Contact $contact): ?DueServices
    {
        $today = $this->unbooked($this->toRemind(), $contact);

        return $today === null ? null : $this->unbooked($this->toRemind(self::TOGETHER_DAYS), $contact);
    }

    /**
     * Null when there is nothing to call the contact about today.
     */
    public function toCallAbout(Contact $contact): ?DueServices
    {
        return $this->unbooked($this->toCall(), $contact);
    }

    /**
     * @return Builder<ServiceReminder>
     */
    private function toRemind(int $ahead = 0): Builder
    {
        $daysBefore = $this->settings->get(ServiceRemindersSettings::class)->email_days_before;

        return ServiceReminder::query()->open()->whereNull('reminded_at')
            ->whereBetween('due_on', [$this->day(-self::LATE_DAYS), $this->day($daysBefore + $ahead)]);
    }

    /**
     * @return Builder<ServiceReminder>
     */
    private function toCall(): Builder
    {
        $daysAfter = $this->settings->get(ServiceRemindersSettings::class)->call_days_after;

        return ServiceReminder::query()->open()->whereNull('call_planned_at')
            ->whereBetween('due_on', [$this->day(-$daysAfter - self::LATE_DAYS), $this->day(-$daysAfter)]);
    }

    private function day(int $fromToday): string
    {
        $clock = Clock::fromSettings($this->settings);

        return $clock->addDays($clock->now(), $fromToday);
    }

    /**
     * @param  Builder<ServiceReminder>  $query
     * @return list<int>
     */
    private function contactIds(Builder $query): array
    {
        return array_values(array_map(intval(...), $query->distinct()->orderBy('contact_id')->pluck('contact_id')->all()));
    }

    /**
     * @param  Builder<ServiceReminder>  $query
     */
    private function unbooked(Builder $query, Contact $contact): ?DueServices
    {
        $reminders = $query->with('asset')->where('contact_id', $contact->id)->orderBy('due_on')->orderBy('id')->get();
        $booked = $this->bookedServices->handle($reminders);
        $due = array_values($reminders->reject(fn (ServiceReminder $reminder): bool => isset($booked[$reminder->id]))->all());

        return $due === [] ? null : new DueServices($due);
    }
}
