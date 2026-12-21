<?php

namespace App\Modules\Integrations\Database\Factories;

use App\Modules\Integrations\Enums\WebhookStatus;
use App\Modules\Integrations\Models\WebhookCall;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Inbound webhooks for tests. Real rows are written only by
 * `Actions\ReceiveWebhook`.
 *
 * @extends Factory<WebhookCall>
 */
class WebhookCallFactory extends Factory
{
    /**
     * @var class-string<WebhookCall>
     */
    protected $model = WebhookCall::class;

    /**
     * Define the model's default state: received a moment ago, not handled yet.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider' => 'fake',
            'event_id' => fake()->unique()->uuid(),
            'event_type' => 'fake.event',
            'connection_id' => null,
            'payload' => '{"id":1}',
            'headers' => ['content-type' => 'application/json'],
            'status' => WebhookStatus::Received,
            'attempts' => 0,
            'received_at' => now(),
            'processed_at' => null,
            'last_error' => null,
        ];
    }

    /**
     * Handled.
     */
    public function processed(): static
    {
        return $this->state(fn (): array => [
            'status' => WebhookStatus::Processed,
            'attempts' => 1,
            'processed_at' => now(),
        ]);
    }

    /**
     * Given up after its last try.
     */
    public function failed(): static
    {
        return $this->state(fn (): array => [
            'status' => WebhookStatus::Failed,
            'attempts' => 5,
            'last_error' => 'Fake provider answered with HTTP 500.',
        ]);
    }

    /**
     * Received while its module was switched off.
     */
    public function ignored(): static
    {
        return $this->state(fn (): array => [
            'status' => WebhookStatus::Ignored,
        ]);
    }
}
