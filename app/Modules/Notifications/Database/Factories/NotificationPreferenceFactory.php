<?php

namespace App\Modules\Notifications\Database\Factories;

use App\Models\User;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Notifications\Models\NotificationPreference;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Stored preference overrides for tests and local seeding. Real rows are
 * written by `Actions\UpdateNotificationPreferences` only.
 *
 * @extends Factory<NotificationPreference>
 */
class NotificationPreferenceFactory extends Factory
{
    /**
     * @var class-string<NotificationPreference>
     */
    protected $model = NotificationPreference::class;

    /**
     * Define the model's default state: mail switched off for a type.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => 'platform.test_notice',
            'channel' => NotificationChannel::Mail,
            'enabled' => false,
        ];
    }

    /**
     * The choice for one channel of one type.
     */
    public function choice(string $type, NotificationChannel $channel, bool $enabled): static
    {
        return $this->state(fn (): array => [
            'type' => $type,
            'channel' => $channel,
            'enabled' => $enabled,
        ]);
    }
}
