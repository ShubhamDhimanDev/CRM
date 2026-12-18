<?php

namespace Tests\Feature\Modules\Notifications\Fixtures;

use Illuminate\Notifications\Notification;

/**
 * Stands in for the web push channel (TASK-0036) and records what it was asked to send.
 */
final class FakePushChannel
{
    /**
     * @var list<array{notifiable: object, notification: Notification}>
     */
    public static array $sent = [];

    public function send(object $notifiable, Notification $notification): void
    {
        self::$sent[] = ['notifiable' => $notifiable, 'notification' => $notification];
    }
}
