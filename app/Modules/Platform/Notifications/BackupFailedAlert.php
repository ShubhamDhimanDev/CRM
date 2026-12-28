<?php

namespace App\Modules\Platform\Notifications;

use App\Modules\Platform\Data\Settings\BrandSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the operators that a backup failed. Sent at once and without reading
 * the settings: the database or the queue may be what failed.
 */
class BackupFailedAlert extends Notification
{
    public function __construct(public string $message) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $appName = BrandSettings::fromArray([])->name();

        return (new MailMessage)
            ->error()
            ->subject("[{$appName}] Backup failed")
            ->line("The last backup of {$appName} (".config()->string('app.url').') did not go well.')
            ->line($this->message)
            ->line('On the server, run `php artisan crm:backup` once the cause is fixed.');
    }
}
