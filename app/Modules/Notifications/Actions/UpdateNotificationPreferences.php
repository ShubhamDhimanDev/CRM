<?php

namespace App\Modules\Notifications\Actions;

use App\Models\User;
use App\Modules\Notifications\Contracts\NotificationTypeRegistry;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Notifications\Models\NotificationPreference;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Saves a user's own mail and push choices per notification type (DES-0008
 * N10). Users manage only their own preferences, so no permission is
 * needed and the change is not audited (DES-0001 "Authorization").
 *
 * Only choices that differ from the type's default are stored: choosing
 * the default again deletes the stored row, so a later change of a type's
 * default reaches every user who never chose otherwise.
 */
class UpdateNotificationPreferences
{
    public function __construct(private readonly NotificationTypeRegistry $types) {}

    /**
     * @param  list<array{type: string, channel: NotificationChannel, enabled: bool}>  $choices
     *
     * @throws InvalidArgumentException when a type is not active or a channel cannot be chosen for it
     */
    public function handle(User $user, array $choices): void
    {
        foreach ($choices as $choice) {
            $type = $this->types->isActive($choice['type']) ? $this->types->get($choice['type']) : null;

            if ($type === null || ! $type->isConfigurable($choice['channel'])) {
                throw new InvalidArgumentException("The [{$choice['channel']->value}] channel of notification type [{$choice['type']}] cannot be chosen.");
            }
        }

        DB::transaction(function () use ($user, $choices): void {
            foreach ($choices as $choice) {
                $type = $this->types->get($choice['type']);
                $attributes = ['user_id' => $user->id, 'type' => $choice['type'], 'channel' => $choice['channel']->value];

                if ($type !== null && $choice['enabled'] === $type->isOnByDefault($choice['channel'])) {
                    NotificationPreference::query()->where($attributes)->delete();

                    continue;
                }

                NotificationPreference::query()->updateOrCreate($attributes, ['enabled' => $choice['enabled']]);
            }
        });
    }
}
