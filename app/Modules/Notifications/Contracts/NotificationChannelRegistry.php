<?php

namespace App\Modules\Notifications\Contracts;

use App\Modules\Notifications\Enums\NotificationChannel;
use Closure;

/**
 * The channels that can deliver right now, and the Laravel notification
 * channel each one uses (DES-0008 N10, "Staff notifications").
 *
 * Bound as a singleton by Notifications, which registers the in-app
 * (`database`) and `mail` channels, and web push once the install has push
 * keys; Communications registers staff SMS, which
 * works while an SMS service is connected. A channel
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
     * Asked before each use, for channels that can come and go.
     *
     * @var array<string, Closure(): bool>
     */
    private array $conditions = [];

    /**
     * Registers or replaces the Laravel channel that delivers a channel.
     *
     * @param  string  $driver  A Laravel channel name (`database`, `mail`) or a channel class name
     * @param  (Closure(): bool)|null  $isAvailable  Whether it can deliver now; null for always
     */
    public function register(NotificationChannel $channel, string $driver, ?Closure $isAvailable = null): void
    {
        unset($this->conditions[$channel->value]);

        if ($isAvailable !== null) {
            $this->conditions[$channel->value] = $isAvailable;
        }

        $this->drivers[$channel->value] = $driver;
    }

    public function isAvailable(NotificationChannel $channel): bool
    {
        return array_key_exists($channel->value, $this->drivers)
            && (! isset($this->conditions[$channel->value]) || ($this->conditions[$channel->value])());
    }

    /**
     * The Laravel channel for a channel, or null when it cannot deliver yet.
     */
    public function driverFor(NotificationChannel $channel): ?string
    {
        return $this->isAvailable($channel) ? $this->drivers[$channel->value] : null;
    }
}
