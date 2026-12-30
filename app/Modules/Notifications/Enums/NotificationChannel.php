<?php

namespace App\Modules\Notifications\Enums;

/**
 * The channels a staff notification can go through (DES-0008 N10,
 * "Staff notifications"). Stored in `notification_preferences.channel`.
 */
enum NotificationChannel: string
{
    /**
     * The in-app notification centre; always on for types that support it.
     */
    case Database = 'database';

    /**
     * Email in the branded layout.
     */
    case Mail = 'mail';

    /**
     * Web push to the user's subscribed devices (TASK-0036).
     */
    case Push = 'push';

    /**
     * SMS to the user's own phone, while an SMS service is connected (DES-0034).
     */
    case Sms = 'sms';

    /**
     * Whether users choose this channel per type; the in-app channel is always on.
     */
    public function isUserConfigurable(): bool
    {
        return $this !== self::Database;
    }

    /**
     * The channels users switch on and off per type.
     *
     * @return list<self>
     */
    public static function userConfigurable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $channel): bool => $channel->isUserConfigurable()));
    }
}
