<?php

namespace App\Modules\Platform\Notifications;

use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\BrandSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Throwable;

/**
 * Tells the install's operators that a queued job failed for good.
 *
 * Sent synchronously (never queued): the queue may be the thing that is broken.
 * The exception message is left out because it can hold record data (SQL
 * values, URLs); it is in the application log with the failed job ID.
 * The brand name comes from settings; when they cannot be read (the
 * database or cache may be what failed), `APP_NAME` is used.
 */
class FailedJobAlert extends Notification
{
    public function __construct(
        public string $jobName,
        public string $queueName,
        public string $connectionName,
        public ?string $jobUuid,
        public string $exceptionClass,
        public int $throttleMinutes,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $appName = $this->brandName();

        $message = (new MailMessage)
            ->error()
            ->subject("[{$appName}] Queued job failed: ".class_basename($this->jobName))
            ->line("A queued job failed on {$appName} (".config()->string('app.url').') and was moved to the failed jobs list.')
            ->line("Job: {$this->jobName}")
            ->line("Queue: {$this->queueName} (connection: {$this->connectionName})")
            ->line("Error: {$this->exceptionClass} (the full message is in the application log).");

        if ($this->jobUuid !== null) {
            $message->line("Failed job ID: {$this->jobUuid}")
                ->line("On the server, inspect it with `php artisan queue:failed` and retry it with `php artisan queue:retry {$this->jobUuid}` once the cause is fixed.");
        } else {
            $message->line('On the server, inspect it with `php artisan queue:failed`.');
        }

        return $message->line("Further failures of this job are logged but not emailed for {$this->throttleMinutes} minutes.");
    }

    /**
     * The brand name, or the `APP_NAME` fallback when settings cannot be read.
     */
    private function brandName(): string
    {
        try {
            return app(Settings::class)->get(BrandSettings::class)->name();
        } catch (Throwable) {
            return BrandSettings::fromArray([])->name();
        }
    }
}
