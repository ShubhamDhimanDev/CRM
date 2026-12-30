<?php

namespace App\Modules\Communications\Database\Factories;

use App\Modules\Communications\Enums\ChatDirection;
use App\Modules\Communications\Enums\ChatMessageKind;
use App\Modules\Communications\Enums\ChatMessageStatus;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\ChatMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChatMessage>
 */
class ChatMessageFactory extends Factory
{
    /**
     * @var class-string<ChatMessage>
     */
    protected $model = ChatMessage::class;

    /**
     * A text the customer wrote.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'chat_id' => Chat::factory(),
            'direction' => ChatDirection::Inbound,
            'kind' => ChatMessageKind::Text,
            'provider_message_id' => 'wamid.'.fake()->unique()->uuid(),
            'text' => fake()->sentence(),
            'occurred_at' => now(),
        ];
    }

    /**
     * A text a user wrote.
     */
    public function outbound(ChatMessageStatus $status = ChatMessageStatus::Sent): static
    {
        return $this->state(fn (): array => [
            'direction' => ChatDirection::Outbound,
            'status' => $status,
            'idempotency_key' => fake()->unique()->uuid(),
            'provider_message_id' => $status === ChatMessageStatus::Queued ? null : 'wamid.'.fake()->unique()->uuid(),
        ]);
    }
}
