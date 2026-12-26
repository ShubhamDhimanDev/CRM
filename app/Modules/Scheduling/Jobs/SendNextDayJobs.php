<?php

namespace App\Modules\Scheduling\Jobs;

use App\Models\User;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Queries\BookingTimes;
use App\Modules\Scheduling\Queries\JobsOfTechnician;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;

/**
 * Sends one technician the jobs of a day (DES-0010 "Notifications", #31):
 * notification type `scheduling.next_day_jobs`. Nothing is sent without jobs
 * or twice for one day.
 */
class SendNextDayJobs implements ShouldQueue
{
    use Queueable;

    /**
     * The notification type Scheduling registers.
     */
    public const string TYPE = 'scheduling.next_day_jobs';

    /**
     * Jobs named, so the text fits a notification.
     */
    private const int JOBS_NAMED = 6;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [30, 300];

    /**
     * @param  string  $day  `Y-m-d`
     */
    public function __construct(public int $technicianId, public string $day)
    {
        $this->onQueue(QueueName::Notifications->value);
    }

    public function handle(NotifyUsers $notifyUsers, JobsOfTechnician $jobsOfTechnician, BookingTimes $times): void
    {
        $technician = User::query()->whereNull('deactivated_at')->find($this->technicianId);

        if ($technician === null) {
            return;
        }

        $jobs = $jobsOfTechnician->on($technician, $this->day);

        if ($jobs->isEmpty()) {
            return;
        }

        $count = $jobs->count();
        $lines = $jobs->take(self::JOBS_NAMED)->map(fn (Booking $job): string => implode(', ', array_filter([
            $times->window($job->starts_at, $job->ends_at).': '.Str::limit($job->deal->title, 40),
            $job->address() === null ? null : Str::limit($job->address(), 70),
        ])))->all();

        if ($count > self::JOBS_NAMED) {
            $lines[] = __('and :count more', ['count' => $count - self::JOBS_NAMED]);
        }

        $notifyUsers->handle(
            self::TYPE,
            [$technician],
            new NotificationData(
                title: trans_choice('You have :count job on :day|You have :count jobs on :day', $count, ['count' => $count, 'day' => $times->day($this->day)]),
                body: implode("\n", $lines),
                url: route('scheduling.my-jobs', absolute: false),
                actionLabel: __('Open my jobs'),
            ),
            "user:{$technician->id}:{$this->day}",
        );
    }
}
