<?php

namespace App\Modules\Scheduling\Queries;

use App\Models\User;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\CursorPage;
use App\Modules\Scheduling\Enums\ServiceReminderStatus;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\ServiceReminder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Service reminders as the pages show them (DES-0028).
 *
 * @phpstan-type ReminderRow array{id: int, contact: array{id: int, name: string}, vehicle: string|null, dueOn: string, isOverdue: bool, servicedOn: string|null, status: string, remindedAt: string|null, callPlannedAt: string|null, booking: array{id: int, time: string, canView: bool}|null, canUpdate: bool}
 */
class ServiceReminderRows
{
    public const string DUE = 'due';

    public const string LATER = 'later';

    public const string CLOSED = 'closed';

    /**
     * What is due within these days is on the first list.
     */
    public const int DUE_WITHIN_DAYS = 30;

    private const int PER_PAGE = 50;

    public function __construct(
        private readonly Settings $settings,
        private readonly BookedServices $bookedServices,
        private readonly BookingTimes $times,
    ) {}

    /**
     * Those of every contact the user may change.
     *
     * @return array{data: list<ReminderRow>, prev_page_url: string|null, next_page_url: string|null}
     */
    public function page(User $user, string $show): array
    {
        $clock = Clock::fromSettings($this->settings);
        $until = $clock->addDays($clock->now(), self::DUE_WITHIN_DAYS);
        $query = ServiceReminder::query()->ofContactsVisibleTo($user, ServiceReminder::UPDATE_PERMISSION);

        $page = match ($show) {
            self::CLOSED => $query->where('status', '!=', ServiceReminderStatus::Open)->orderByDesc('due_on')->orderByDesc('id'),
            self::LATER => $query->open()->where('due_on', '>', $until)->orderBy('due_on')->orderBy('id'),
            default => $query->open()->where('due_on', '<=', $until)->orderBy('due_on')->orderBy('id'),
        };

        $reminders = $page->with(['contact', 'asset'])->cursorPaginate(self::PER_PAGE)->withQueryString();
        $rows = collect($this->rows(collect($reminders->items()), $user))->keyBy('id');

        return CursorPage::of($reminders, fn (ServiceReminder $reminder): array => $rows[$reminder->id]);
    }

    /**
     * The open ones the query gives, the first due first.
     *
     * @param  Builder<ServiceReminder>  $query
     * @return list<ReminderRow>
     */
    public function open(Builder $query, User $user): array
    {
        return $this->rows($query->open()->ofContactsVisibleTo($user, Contact::VIEW_PERMISSION)
            ->with(['contact', 'asset'])->orderBy('due_on')->orderBy('id')->limit(self::PER_PAGE)->get(), $user);
    }

    /**
     * @param  Collection<int, ServiceReminder>  $reminders
     * @return list<ReminderRow>
     */
    private function rows(Collection $reminders, User $user): array
    {
        $clock = Clock::fromSettings($this->settings);
        $today = $clock->localDate($clock->now());
        $booked = $this->bookedServices->handle($reminders->filter(fn (ServiceReminder $reminder): bool => $reminder->status === ServiceReminderStatus::Open));

        return array_values($reminders->map(function (ServiceReminder $reminder) use ($booked, $today, $user): array {
            $isOpen = $reminder->status === ServiceReminderStatus::Open;
            $booking = $booked[$reminder->id] ?? null;

            return [
                'id' => $reminder->id,
                'contact' => ['id' => $reminder->contact_id, 'name' => $reminder->contact->display_name],
                'vehicle' => $reminder->vehicleName(),
                'dueOn' => $reminder->due_on,
                'isOverdue' => $isOpen && $booking === null && $reminder->due_on < $today,
                'servicedOn' => $reminder->serviced_on,
                'status' => $reminder->status->value,
                'remindedAt' => $reminder->reminded_at?->toIso8601String(),
                'callPlannedAt' => $reminder->call_planned_at?->toIso8601String(),
                'booking' => $booking instanceof Booking ? ['id' => $booking->id, 'time' => $this->times->of($booking), 'canView' => $user->can('view', $booking)] : null,
                'canUpdate' => $isOpen && $user->can('update', $reminder),
            ];
        })->all());
    }
}
