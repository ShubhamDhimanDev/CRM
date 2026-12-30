<?php

namespace App\Modules\Communications\Database\Factories;

use App\Modules\Communications\Models\Chat;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends Factory<Chat>
 */
class ChatFactory extends Factory
{
    /**
     * @var class-string<Chat>
     */
    protected $model = Chat::class;

    /**
     * A chat the customer wrote in a moment ago, which waits for an answer.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'channel' => 'whatsapp',
            'account_id' => '106540352242922',
            'customer_id' => 'AU.'.fake()->unique()->numerify('###############'),
            'phone' => '+614'.fake()->unique()->numerify('########'),
            'profile_name' => fake()->firstName(),
            'contact_id' => Contact::factory(),
            'unread_count' => 1,
            'last_message_at' => now(),
            'last_inbound_at' => now(),
        ];
    }

    public function about(Model $record): static
    {
        return $this->state(['context_type' => $record->getMorphClass(), 'context_id' => $record->getKey()]);
    }

    /**
     * The customer wrote so long ago that only a template may be sent.
     */
    public function outsideWindow(): static
    {
        return $this->state(['last_message_at' => now()->subDays(3), 'last_inbound_at' => now()->subDays(3)]);
    }

    public function done(): static
    {
        return $this->state(['unread_count' => 0, 'done_at' => now()]);
    }
}
