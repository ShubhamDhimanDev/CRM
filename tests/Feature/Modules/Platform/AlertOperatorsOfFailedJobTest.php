<?php

use App\Modules\Platform\Notifications\FailedJobAlert;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class AlwaysFailingImportJob implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        throw new RuntimeException('The import file is missing.');
    }
}

/**
 * A failed-job event for a job of the given class, as the sync queue raises it.
 */
function failedJobEvent(string $jobClass = 'App\\Modules\\Leads\\Jobs\\ImportLeads', string $uuid = 'b6f0c1de-0000-4000-8000-000000000001'): JobFailed
{
    $payload = json_encode([
        'uuid' => $uuid,
        'displayName' => $jobClass,
        'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
        'data' => [],
    ], JSON_THROW_ON_ERROR);

    return new JobFailed('sync', new SyncJob(app(), $payload, 'sync', 'sync'), new RuntimeException('The import file is missing.'));
}

it('stores a job that fails on a worker as failed and emails the configured addresses', function () {
    Exceptions::fake();
    Notification::fake();
    config([
        'queue.default' => 'database',
        'queue.failed_alert.mail_to' => 'ops@example.test, owner@example.test',
    ]);

    AlwaysFailingImportJob::dispatch()->onQueue('imports');

    $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--queue' => 'imports', '--tries' => 1])
        ->assertSuccessful();

    $this->artisan('queue:failed')->expectsOutputToContain('AlwaysFailingImportJob');

    Notification::assertSentOnDemand(
        FailedJobAlert::class,
        fn (FailedJobAlert $alert, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === ['ops@example.test', 'owner@example.test']
            && $alert->jobName === AlwaysFailingImportJob::class
            && $alert->queueName === 'imports'
            && $alert->exceptionClass === RuntimeException::class,
    );
});

it('logs every failed job at error level', function () {
    Log::spy();

    event(failedJobEvent());

    Log::shouldHaveReceived('error')->withArgs(
        fn (string $message, array $context): bool => $message === 'Queued job [App\\Modules\\Leads\\Jobs\\ImportLeads] failed.'
            && $context['queue'] === 'sync'
            && $context['connection'] === 'sync'
            && $context['uuid'] === 'b6f0c1de-0000-4000-8000-000000000001'
            && $context['exception'] instanceof RuntimeException,
    )->once();
});

it('does not email anyone when no alert address is configured', function () {
    Notification::fake();
    config(['queue.failed_alert.mail_to' => null]);

    event(failedJobEvent());

    Notification::assertNothingSent();
});

it('emails each job class at most once per throttle window', function () {
    Notification::fake();
    config(['queue.failed_alert.mail_to' => 'ops@example.test']);

    event(failedJobEvent());
    event(failedJobEvent(uuid: 'b6f0c1de-0000-4000-8000-000000000002'));
    event(failedJobEvent('App\\Modules\\Reporting\\Jobs\\ExportDeals'));

    Notification::assertSentOnDemandTimes(FailedJobAlert::class, 2);

    $this->travel(16)->minutes();
    event(failedJobEvent(uuid: 'b6f0c1de-0000-4000-8000-000000000003'));

    Notification::assertSentOnDemandTimes(FailedJobAlert::class, 3);
});

it('logs instead of throwing when the alert email cannot be sent, and tries again on the next failure', function () {
    Log::spy();
    config([
        'queue.failed_alert.mail_to' => 'ops@example.test',
        'mail.default' => 'missing-mailer',
    ]);

    event(failedJobEvent());
    event(failedJobEvent(uuid: 'b6f0c1de-0000-4000-8000-000000000002'));

    Log::shouldHaveReceived('error')->withArgs(
        fn (string $message): bool => $message === 'Could not send the failed-job alert for [App\\Modules\\Leads\\Jobs\\ImportLeads].',
    )->twice();
});
