<?php

namespace App\Modules\Notifications\Notifications;

use App\Models\User;
use App\Modules\Notifications\Jobs\SendPushToDevice;
use App\Modules\Notifications\Models\PushSubscription;
use Illuminate\Notifications\Notification;

/**
 * The Laravel channel behind `push` (DES-0008 "Staff notifications"). Each of
 * the user's devices gets a job of its own, so a device that has to be tried
 * again never makes the others show the message twice.
 */
class WebPushChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User || ! $notification instanceof StaffNotification) {
            return;
        }

        $message = $notification->toPush($notifiable);

        PushSubscription::query()
            ->where('user_id', $notifiable->id)
            ->pluck('id')
            ->each(fn (int $id) => SendPushToDevice::dispatch($id, $message));
    }
}
