<?php

namespace App\Modules\Communications\Database\Factories;

use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * Customer messages for tests. Real rows are written when a message is sent.
 *
 * @extends Factory<CustomerMessage>
 */
class CustomerMessageFactory extends Factory
{
    /**
     * @var class-string<CustomerMessage>
     */
    protected $model = CustomerMessage::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'template_key' => 'quote_sent',
            'channel' => ChannelType::Email,
            'contact_id' => Contact::factory(),
            'to_address' => fake()->safeEmail(),
            'subject' => 'Hello',
            'body' => 'Thank you for your enquiry.',
            'status' => MessageStatus::Queued,
        ];
    }

    public function about(Model $context): static
    {
        return $this->state(fn (): array => ['context_type' => $context->getMorphClass(), 'context_id' => $context->getKey()]);
    }

    public function sent(): static
    {
        return $this->state(fn (): array => ['status' => MessageStatus::Sent, 'sent_at' => now()]);
    }

    public function failed(string $error): static
    {
        return $this->state(fn (): array => ['status' => MessageStatus::Failed, 'error' => $error]);
    }

    /**
     * The contact could not be reached.
     */
    public function skipped(string $reason): static
    {
        return $this->state(fn (): array => ['status' => MessageStatus::Skipped, 'to_address' => null, 'error' => $reason]);
    }
}
