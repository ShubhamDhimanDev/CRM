<?php

namespace App\Modules\Notifications\Contracts;

use App\Modules\Notifications\Data\NotificationType;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Platform\Contracts\ModuleRegistry;
use InvalidArgumentException;

/**
 * Every staff notification type of the install (DES-0008 N10, "Staff
 * notifications").
 *
 * Bound as a singleton by Notifications. Each module registers its own
 * types from its service provider's `boot()`, for example:
 *
 * ```php
 * $this->callAfterResolving(NotificationTypeRegistry::class, function (NotificationTypeRegistry $types): void {
 *     $types->register(new NotificationType(
 *         key: 'leads.new_lead_assigned',
 *         label: 'New lead assigned to me',
 *         description: 'When a new lead is assigned to you.',
 *         channels: [NotificationChannel::Database, NotificationChannel::Mail, NotificationChannel::Push],
 *         defaults: [NotificationChannel::Mail, NotificationChannel::Push],
 *     ));
 * });
 * ```
 *
 * Types live in memory per process. Types of disabled modules are not sent
 * and not shown on the preferences page (ADR-0009 section 5).
 */
final class NotificationTypeRegistry
{
    /**
     * A type key: `<module-key>.<snake_case name>`.
     */
    private const string KEY_PATTERN = '/^(?:[a-z][a-z0-9]*(?:_[a-z0-9]+)*|ext-[a-z0-9]+(?:-[a-z0-9]+)*)\.[a-z][a-z0-9]*(?:_[a-z0-9]+)*$/';

    /**
     * The longest key, the size of `notification_preferences.type`.
     */
    public const int KEY_MAX = 100;

    /**
     * Types keyed by type key, in registration order.
     *
     * @var array<string, NotificationType>
     */
    private array $types = [];

    public function __construct(private readonly ModuleRegistry $modules) {}

    /**
     * Registers one or more types.
     *
     * @throws InvalidArgumentException when a key is invalid or taken, or the channels contradict each other
     */
    public function register(NotificationType ...$types): void
    {
        foreach ($types as $type) {
            $this->validate($type);

            $this->types[$type->key] = $type;
        }
    }

    /**
     * Every registered type keyed by type key, in registration order.
     *
     * @return array<string, NotificationType>
     */
    public function all(): array
    {
        return $this->types;
    }

    public function get(string $key): ?NotificationType
    {
        return $this->types[$key] ?? null;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->types);
    }

    /**
     * Whether the type exists and its module is switched on.
     */
    public function isActive(string $key): bool
    {
        $type = $this->get($key);

        return $type !== null && $this->modules->isEnabled($type->module());
    }

    /**
     * The types of enabled modules, keyed by type key, in registration order.
     *
     * @return array<string, NotificationType>
     */
    public function active(): array
    {
        $enabled = $this->modules->enabled();

        return array_filter($this->types, fn (NotificationType $type): bool => in_array($type->module(), $enabled, true));
    }

    private function validate(NotificationType $type): void
    {
        if (strlen($type->key) > self::KEY_MAX || preg_match(self::KEY_PATTERN, $type->key) !== 1) {
            throw new InvalidArgumentException("Notification type [{$type->key}] must be named `<module-key>.<snake_case name>` in at most ".self::KEY_MAX.' characters.');
        }

        if (array_key_exists($type->key, $this->types)) {
            throw new InvalidArgumentException("Notification type [{$type->key}] is already registered.");
        }

        if ($type->channels === []) {
            throw new InvalidArgumentException("Notification type [{$type->key}] must support at least one channel.");
        }

        foreach ([...$type->defaults, ...$type->mandatory] as $channel) {
            if (! $channel->isUserConfigurable()) {
                throw new InvalidArgumentException("Notification type [{$type->key}] lists the in-app channel as a default or mandatory channel; it is always on when supported.");
            }

            if (! $type->supports($channel)) {
                throw new InvalidArgumentException("Notification type [{$type->key}] lists the [{$channel->value}] channel as a default or mandatory channel but does not support it.");
            }
        }

        if (count(array_unique(array_map(fn (NotificationChannel $channel): string => $channel->value, $type->channels))) !== count($type->channels)) {
            throw new InvalidArgumentException("Notification type [{$type->key}] lists a channel more than once.");
        }
    }
}
