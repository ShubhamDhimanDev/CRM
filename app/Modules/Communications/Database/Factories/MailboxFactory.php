<?php

namespace App\Modules\Communications\Database\Factories;

use App\Models\User;
use App\Modules\Communications\Enums\MailboxStatus;
use App\Modules\Communications\Models\Mailbox;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Mailbox>
 */
class MailboxFactory extends Factory
{
    /**
     * @var class-string<Mailbox>
     */
    protected $model = Mailbox::class;

    /**
     * An active mailbox that was read up to now.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'provider' => 'google_workspace',
            'address' => fake()->unique()->safeEmail(),
            'status' => MailboxStatus::Active,
            'sync_cursor' => '1',
            'connected_at' => now(),
            'synced_at' => now(),
        ];
    }

    public function disconnected(): static
    {
        return $this->state(['status' => MailboxStatus::Disconnected, 'sync_cursor' => null]);
    }
}
