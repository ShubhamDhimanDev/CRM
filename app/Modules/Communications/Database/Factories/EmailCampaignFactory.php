<?php

namespace App\Modules\Communications\Database\Factories;

use App\Models\User;
use App\Modules\Communications\Enums\CampaignStatus;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Models\EmailCampaign;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Email campaigns for tests. Real rows are written by
 * `Actions\SaveEmailCampaign`.
 *
 * @extends Factory<EmailCampaign>
 */
class EmailCampaignFactory extends Factory
{
    /**
     * @var class-string<EmailCampaign>
     */
    protected $model = EmailCampaign::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Winter tyres',
            'subject' => 'Get ready for winter',
            'body' => 'Hi {{ contact.first_name | "there" }}',
            'filters' => [],
            'status' => CampaignStatus::Draft,
        ];
    }

    public function sms(): static
    {
        return $this->state(fn (): array => ['channel' => ChannelType::Sms, 'subject' => '']);
    }

    public function sendingBy(User $user): static
    {
        return $this->state(fn (): array => ['status' => CampaignStatus::Sending, 'sent_by' => $user->id, 'started_at' => now()]);
    }
}
