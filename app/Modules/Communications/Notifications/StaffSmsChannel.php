<?php

namespace App\Modules\Communications\Notifications;

use App\Models\User;
use App\Modules\Communications\Data\MessageNotDelivered;
use App\Modules\Communications\Data\TextMessage;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Queries\MessageChannels;
use Illuminate\Notifications\Notification;

/**
 * The Laravel channel that sends staff alerts by SMS (DES-0034, #25), with
 * the service that also reaches customers. Users without a phone number in
 * their profile get none.
 */
class StaffSmsChannel
{
    public function __construct(private readonly MessageChannels $channels) {}

    /**
     * @throws MessageNotDelivered when another try can help
     */
    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User || $notifiable->phone === null || ! method_exists($notification, 'toSms')) {
            return;
        }

        try {
            $this->channels->find(ChannelType::Sms)?->send(new TextMessage($notifiable->phone, $notification->toSms($notifiable), "alert-{$notification->id}"));
        } catch (MessageNotDelivered $exception) {
            if (! $exception->isFinal) {
                throw $exception;
            }
        }
    }
}
