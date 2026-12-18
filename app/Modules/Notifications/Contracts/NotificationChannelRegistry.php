<?php

namespace App\Modules\Notifications\Contracts;

use App\Modules\Notifications\Enums\NotificationChannel;

/**
 * The channels that can deliver right now, and the Laravel notification
 * channel each one uses (DES-0008 N10, "Staff notifications").
 *
 * Bound as a singleton by Notifications, which registers the in-app
 * (`database`) and `mail` channels. Web push is registered by TASK-0036
 * with its channel class, staff SMS later by Communications. A channel
 * that is not registered is skipped when sending, while users can still
 * store a preference for it.
 */
final class NotificationChannelRegistry
{
    /**
     * Laravel channel names or channel classes keyed by channel value.
     *
     * @var array<string, string>
     */
    private array $drivers = [];

    /**
     * Registers or replaces the Laravel channel that delivers a channel.
     *
     * @param  string  $driver  A Laravel channel name (`database`, `mail`) or a channel class name
     */
    public function register(NotificationChannel $channel, string $driver): void
    {
        $this->drivers[$channel->value] = $driver;
    }

    public function isAvailable(NotificationChannel $channel): bool
    {
        return array_key_exists($channel->value, $this->drivers);
    }

    /**
     * The Laravel channel for a channel, or null when it cannot deliver yet.
     */
    public function driverFor(NotificationChannel $channel): ?string
    {
        return $this->drivers[$channel->value] ?? null;
    }
}
