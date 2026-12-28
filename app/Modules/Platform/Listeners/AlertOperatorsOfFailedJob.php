<?php

namespace App\Modules\Platform\Listeners;

use App\Modules\Platform\Notifications\FailedJobAlert;
use App\Modules\Platform\Queries\OperatorAddresses;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Raises an alert when a queued job fails for good (TASK-0039).
 *
 * Every failure is logged at error level. When `queue.failed_alert.mail_to`
 * is set, the listed addresses also get an email, at most once per job class
 * per throttle window. Runs synchronously inside the worker, so it never
 * depends on the queue that may be failing.
 */
class AlertOperatorsOfFailedJob
{
    public function __construct(private readonly OperatorAddresses $operatorAddresses) {}

    public function handle(JobFailed $event): void
    {
        $jobName = $event->job->resolveName();

        $context = [
            'job' => $jobName,
            'queue' => $event->job->getQueue(),
            'connection' => $event->connectionName,
            'uuid' => $event->job->uuid(),
            'exception' => $event->exception,
        ];

        Log::error("Queued job [{$jobName}] failed.", $context);

        $recipients = $this->operatorAddresses->all();

        if ($recipients === []) {
            return;
        }

        $throttleKey = 'platform:failed-job-alert:'.sha1($jobName);
        $throttleMinutes = config()->integer('queue.failed_alert.throttle_minutes');

        try {
            if (! Cache::add($throttleKey, true, now()->addMinutes($throttleMinutes))) {
                return;
            }

            Notification::route('mail', $recipients)->notifyNow(new FailedJobAlert(
                jobName: $jobName,
                queueName: (string) $event->job->getQueue(),
                connectionName: $event->connectionName,
                jobUuid: $event->job->uuid(),
                exceptionClass: $event->exception::class,
                throttleMinutes: $throttleMinutes,
            ));
        } catch (Throwable $exception) {
            Cache::forget($throttleKey);

            Log::error("Could not send the failed-job alert for [{$jobName}].", ['exception' => $exception]);
        }
    }
}
