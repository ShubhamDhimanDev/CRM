<?php

namespace App\Modules\Communications\Database\Factories;

use App\Modules\Communications\Enums\EmailDirection;
use App\Modules\Communications\Models\Email;
use App\Modules\Communications\Models\EmailThread;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Email>
 */
class EmailFactory extends Factory
{
    /**
     * @var class-string<Email>
     */
    protected $model = Email::class;

    /**
     * A received email with a text.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'email_thread_id' => EmailThread::factory(),
            'mailbox_id' => fn (array $attributes): int => EmailThread::query()->whereKey($attributes['email_thread_id'])->firstOrFail()->mailbox_id,
            'direction' => EmailDirection::Inbound,
            'provider_message_id' => fake()->unique()->uuid(),
            'from' => ['address' => fake()->safeEmail(), 'name' => fake()->name()],
            'to' => [['address' => fake()->safeEmail(), 'name' => null]],
            'text' => fake()->paragraph(),
            'occurred_at' => now(),
        ];
    }
}
