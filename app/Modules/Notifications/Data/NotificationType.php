<?php

namespace App\Modules\Notifications\Data;

use App\Modules\Notifications\Enums\NotificationChannel;

/**
 * One kind of staff notification a module sends (DES-0008 "Staff
 * notifications"), registered with `Contracts\NotificationTypeRegistry`.
 *
 * The in-app channel, when the type supports it, is always on. Mail and
 * push are on or off per user: a stored preference wins over the default,
 * except for mandatory channels, which users cannot turn off. The registry
 * validates the declaration.
 */
final readonly class NotificationType
{
    /**
     * @param  string  $key  `<module-key>.<name>`, for example `leads.new_lead_assigned`; at most 100 characters
     * @param  string  $label  Shown on the preferences page, for example "New lead assigned to me"
     * @param  string  $description  One sentence explaining when the notification is sent
     * @param  list<NotificationChannel>  $channels  The channels the type supports
     * @param  list<NotificationChannel>  $defaults  The mail and push channels that are on until the user changes them
     * @param  list<NotificationChannel>  $mandatory  The mail and push channels users cannot turn off, for example mail for a security notice
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $description,
        public array $channels,
        public array $defaults = [],
        public array $mandatory = [],
    ) {}

    /**
     * The owning module key, the first part of the key.
     */
    public function module(): string
    {
        return explode('.', $this->key)[0];
    }

    public function supports(NotificationChannel $channel): bool
    {
        return in_array($channel, $this->channels, true);
    }

    /**
     * Whether the user may switch the channel on and off for this type:
     * supported, not the in-app channel and not mandatory.
     */
    public function isConfigurable(NotificationChannel $channel): bool
    {
        return $channel->isUserConfigurable()
            && $this->supports($channel)
            && ! in_array($channel, $this->mandatory, true);
    }

    /**
     * Whether the channel is used when the user has stored no preference.
     */
    public function isOnByDefault(NotificationChannel $channel): bool
    {
        if (! $this->supports($channel)) {
            return false;
        }

        return ! $channel->isUserConfigurable()
            || in_array($channel, $this->mandatory, true)
            || in_array($channel, $this->defaults, true);
    }

    /**
     * Whether the channel is used for a user, given their stored preference
     * (null when they stored none).
     */
    public function isOnFor(NotificationChannel $channel, ?bool $preference): bool
    {
        if (! $this->isConfigurable($channel)) {
            return $this->isOnByDefault($channel);
        }

        return $preference ?? $this->isOnByDefault($channel);
    }
}
