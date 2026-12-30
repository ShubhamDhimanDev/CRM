<?php

namespace App\Modules\Notifications\Queries;

use App\Models\User;
use App\Modules\Notifications\Contracts\NotificationChannelRegistry;
use App\Modules\Notifications\Contracts\NotificationTypeRegistry;
use App\Modules\Notifications\Data\NotificationType;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Platform\Contracts\ModuleRegistry;

/**
 * Resolves which channels a notification type uses for each user: the
 * type's defaults plus the user's stored overrides (DES-0008 N10).
 *
 * @phpstan-type ChannelChoice array{channel: string, enabled: bool, configurable: bool, mandatory: bool, available: bool}
 * @phpstan-type TypeChoices array{key: string, label: string, description: string, inApp: bool, channels: list<ChannelChoice>}
 * @phpstan-type ModuleChoices array{module: string, label: string, types: list<TypeChoices>}
 */
class NotificationPreferences
{
    public function __construct(
        private readonly NotificationTypeRegistry $types,
        private readonly NotificationChannelRegistry $channels,
        private readonly ModuleRegistry $modules,
    ) {}

    /**
     * The channels the type uses for each user, keyed by user id, with one
     * query for every user's overrides. Channels that cannot deliver yet are
     * left out.
     *
     * @param  list<int>  $userIds
     * @return array<int, list<NotificationChannel>>
     */
    public function channelsFor(NotificationType $type, array $userIds): array
    {
        $overrides = $this->overrides($userIds, [$type->key]);
        $channels = [];

        foreach ($userIds as $userId) {
            $channels[$userId] = array_values(array_filter(
                $type->channels,
                fn (NotificationChannel $channel): bool => $this->channels->isAvailable($channel)
                    && $type->isOnFor($channel, $overrides[$userId][$type->key][$channel->value] ?? null),
            ));
        }

        return $channels;
    }

    /**
     * The preferences page: every type of an enabled module, grouped by
     * module in registration order, with the user's effective choice per
     * mail and push channel the type supports. SMS shows only while a service
     * is connected: most installs have none.
     *
     * @return list<ModuleChoices>
     */
    public function forUser(User $user): array
    {
        $types = $this->types->active();
        $overrides = $this->overrides([$user->id], array_keys($types))[$user->id] ?? [];
        $groups = [];

        foreach ($types as $type) {
            $module = $type->module();
            $groups[$module] ??= ['module' => $module, 'label' => $this->modules->label($module), 'types' => []];

            $groups[$module]['types'][] = [
                'key' => $type->key,
                'label' => $type->label,
                'description' => $type->description,
                'inApp' => $type->supports(NotificationChannel::Database),
                'channels' => array_values(array_map(
                    fn (NotificationChannel $channel): array => [
                        'channel' => $channel->value,
                        'enabled' => $type->isOnFor($channel, $overrides[$type->key][$channel->value] ?? null),
                        'configurable' => $type->isConfigurable($channel),
                        'mandatory' => in_array($channel, $type->mandatory, true),
                        'available' => $this->channels->isAvailable($channel),
                    ],
                    array_filter($type->channels, fn (NotificationChannel $channel): bool => $channel->isUserConfigurable()
                        && ($channel !== NotificationChannel::Sms || $this->channels->isAvailable($channel))),
                )),
            ];
        }

        return array_values($groups);
    }

    /**
     * Stored choices keyed by user id, type key and channel value.
     *
     * @param  list<int>  $userIds
     * @param  list<string>  $typeKeys
     * @return array<int, array<string, array<string, bool>>>
     */
    private function overrides(array $userIds, array $typeKeys): array
    {
        if ($userIds === [] || $typeKeys === []) {
            return [];
        }

        $overrides = [];

        NotificationPreference::query()
            ->whereIn('user_id', $userIds)
            ->whereIn('type', $typeKeys)
            ->get(['user_id', 'type', 'channel', 'enabled'])
            ->each(function (NotificationPreference $preference) use (&$overrides): void {
                $overrides[$preference->user_id][$preference->type][$preference->channel->value] = $preference->enabled;
            });

        return $overrides;
    }
}
