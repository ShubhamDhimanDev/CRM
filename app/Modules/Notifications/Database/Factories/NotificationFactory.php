<?php

namespace App\Modules\Notifications\Database\Factories;

use App\Models\User;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Notifications\StaffNotification;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Stored in-app notifications for tests and local seeding. Real rows are
 * written by the database channel when `Actions\NotifyUsers` sends.
 *
 * @extends Factory<Notification>
 */
class NotificationFactory extends Factory
{
    /**
     * @var class-string<Notification>
     */
    protected $model = Notification::class;

    /**
     * Define the model's default state: an unread notification for a new user.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => (string) Str::uuid(),
            'type' => StaffNotification::class,
            'notifiable_type' => (new User)->getMorphClass(),
            'notifiable_id' => User::factory(),
            'data' => [
                'type_key' => 'platform.test_notice',
                'title' => fake()->sentence(4),
                'body' => fake()->sentence(),
                'url' => '/dashboard',
                'subject_type' => null,
                'subject_id' => null,
            ],
            'read_at' => null,
        ];
    }

    /**
     * Sent to the given user.
     */
    public function forUser(User $user): static
    {
        return $this->state(fn (): array => [
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->id,
        ]);
    }

    /**
     * Already read.
     */
    public function read(): static
    {
        return $this->state(fn (): array => [
            'read_at' => now(),
        ]);
    }
}
