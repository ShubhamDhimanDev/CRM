<?php

namespace App\Modules\Leads\Database\Factories;

use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Pipelines\Models\Deal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Deal attributions for tests. Real rows are written by `CaptureLead`.
 *
 * @extends Factory<LeadAttribution>
 */
class LeadAttributionFactory extends Factory
{
    /**
     * @var class-string<LeadAttribution>
     */
    protected $model = LeadAttribution::class;

    /**
     * Define the model's default state: a direct visit through a
     * form, inside the service areas.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'deal_id' => Deal::factory(),
            'source_id' => LeadSource::factory(),
            'channel' => 'direct',
            'landing_page' => fake()->url(),
            'postcode' => fake()->numerify('####'),
            'out_of_area' => false,
            'captured_at' => now(),
        ];
    }

    /**
     * From a Meta ad: paid social with campaign details.
     */
    public function fromAd(): static
    {
        return $this->state(fn (): array => [
            'channel' => 'paid_social',
            'click_ids' => ['fbclid' => fake()->sha1()],
            'campaign_id' => fake()->numerify('##########'),
            'campaign_name' => rtrim(fake()->sentence(3), '.'),
            'adset_name' => rtrim(fake()->sentence(2), '.'),
            'ad_name' => rtrim(fake()->sentence(2), '.'),
            'form_name' => 'Quote form',
        ]);
    }

    public function outOfArea(): static
    {
        return $this->state(fn (): array => ['out_of_area' => true, 'service_area_id' => null]);
    }
}
