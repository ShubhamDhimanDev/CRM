<?php

namespace App\Modules\Communications\Database\Factories;

use App\Modules\Communications\Models\EmailThread;
use App\Modules\Communications\Models\Mailbox;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmailThread>
 */
class EmailThreadFactory extends Factory
{
    /**
     * @var class-string<EmailThread>
     */
    protected $model = EmailThread::class;

    /**
     * A conversation about no record; attach contacts and a `context`.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mailbox_id' => Mailbox::factory(),
            'provider_thread_id' => fake()->unique()->uuid(),
            'subject' => fake()->sentence(4),
            'is_private' => false,
            'last_email_at' => now(),
        ];
    }

    public function private(): static
    {
        return $this->state(['is_private' => true]);
    }
}
