<?php

namespace App\Modules\Communications\Database\Factories;

use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Models\MessageTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Message templates for tests. Real rows are seeded by packs.
 *
 * @extends Factory<MessageTemplate>
 */
class MessageTemplateFactory extends Factory
{
    /**
     * @var class-string<MessageTemplate>
     */
    protected $model = MessageTemplate::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => fake()->unique()->lexify('template_????????'),
            'channel' => ChannelType::Email,
            'name' => 'Test template',
            'subject' => 'Hello',
            'body' => 'Thank you for your enquiry.',
            'is_active' => true,
        ];
    }

    public function sms(): static
    {
        return $this->state(fn (): array => ['channel' => ChannelType::Sms, 'subject' => null]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
