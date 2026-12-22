<?php

namespace App\Modules\Leads\Database\Factories;

use App\Modules\Leads\Enums\SubmissionStatus;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Pipelines\Models\Deal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Inbound attempts for tests. Real rows are written by the capture
 * endpoint, the ad-platform handler, manual entry and imports.
 *
 * @extends Factory<LeadSubmission>
 */
class LeadSubmissionFactory extends Factory
{
    /**
     * @var class-string<LeadSubmission>
     */
    protected $model = LeadSubmission::class;

    /**
     * Define the model's default state: a form post waiting to be
     * processed.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source_id' => LeadSource::factory(),
            'external_id' => null,
            'status' => SubmissionStatus::Pending,
            'deal_id' => null,
            'payload' => ['name' => fake()->name(), 'email' => fake()->safeEmail()],
            'rejection' => null,
            'ip_address' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
            'received_at' => now(),
            'processed_at' => null,
        ];
    }

    /**
     * Processed into the deal: a new lead, or added to an open one.
     */
    public function createdDeal(?Deal $deal = null, bool $attached = false): static
    {
        return $this->state(fn (): array => [
            'status' => $attached ? SubmissionStatus::Attached : SubmissionStatus::Created,
            'deal_id' => $deal->id ?? Deal::factory(),
            'processed_at' => now(),
        ]);
    }

    public function rejected(SubmissionStatus $status = SubmissionStatus::RejectedSpam, string $reason = 'honeypot'): static
    {
        return $this->state(fn (): array => ['status' => $status, 'rejection' => $reason, 'processed_at' => now()]);
    }

    /**
     * Received the given number of days ago.
     */
    public function daysOld(int $days): static
    {
        return $this->state(fn (): array => ['received_at' => now()->subDays($days)]);
    }
}
