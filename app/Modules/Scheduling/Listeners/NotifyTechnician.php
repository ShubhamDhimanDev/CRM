<?php

namespace App\Modules\Scheduling\Listeners;

use App\Models\User;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Events\BookingCancelled;
use App\Modules\Scheduling\Events\BookingCreated;
use App\Modules\Scheduling\Events\BookingRescheduled;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Queries\BookingTimes;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Tells technicians of new, moved and cancelled jobs (DES-0010
 * "Notifications"): `scheduling.booking_assigned` and
 * `scheduling.booking_changed`. Not about their own changes, and not about a
 * job that is over.
 */
class NotifyTechnician implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    /**
     * The notification types Scheduling registers.
     */
    public const string ASSIGNED = 'scheduling.booking_assigned';

    public const string CHANGED = 'scheduling.booking_changed';

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 60];

    public function __construct(
        private readonly NotifyUsers $notifyUsers,
        private readonly BookingTimes $times,
    ) {}

    public function viaQueue(): string
    {
        return QueueName::Notifications->value;
    }

    public function handle(BookingCreated|BookingRescheduled|BookingCancelled $event): void
    {
        $booking = Booking::query()->with(['deal', 'technician'])->find($event->bookingId);

        if ($booking === null || $booking->ends_at->isPast()) {
            return;
        }

        if ($event instanceof BookingCancelled) {
            $this->tell($booking->technician, $event->actorId, self::CHANGED, __('Job cancelled'), $booking, 'cancelled');

            return;
        }

        // Cancelled right after; that has its own message.
        if ($booking->status === BookingStatus::Cancelled) {
            return;
        }

        if ($event instanceof BookingCreated) {
            $this->tell($booking->technician, $event->actorId, self::ASSIGNED, __('New job for you'), $booking, 'assigned');

            return;
        }

        if ($event->oldTechnicianId === $booking->technician_id) {
            $this->tell($booking->technician, $event->actorId, self::CHANGED, __('Your job was moved'), $booking, "moved:{$event->move}");

            return;
        }

        $this->tell($booking->technician, $event->actorId, self::ASSIGNED, __('New job for you'), $booking, "assigned:{$event->move}");
        $this->tell(User::query()->find($event->oldTechnicianId), $event->actorId, self::CHANGED, __('Your job was given to :name', ['name' => $booking->technician->name]), $booking, "taken:{$event->move}", isTheirs: false);
    }

    private function tell(?User $technician, ?int $actorId, string $type, string $title, Booking $booking, string $what, bool $isTheirs = true): void
    {
        if ($technician === null || $technician->deactivated_at !== null || $technician->id === $actorId) {
            return;
        }

        $lines = [$booking->deal->title, $isTheirs ? $this->times->of($booking) : null, $isTheirs ? $booking->address() : null];

        $this->notifyUsers->handle($type, [$technician], new NotificationData(
            title: $title,
            body: implode("\n", array_filter($lines, fn (?string $line): bool => $line !== null)),
            url: $isTheirs ? route('scheduling.bookings.show', $booking, absolute: false) : route('scheduling.my-jobs', absolute: false),
            // Who lost the job cannot open it any more, and a subject would stop the message.
            subject: $isTheirs ? $booking : null,
        ), "booking:{$booking->id}:{$what}");
    }
}
