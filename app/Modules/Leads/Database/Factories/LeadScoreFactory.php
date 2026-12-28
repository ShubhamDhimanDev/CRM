<?php

namespace App\Modules\Leads\Database\Factories;

use App\Modules\Leads\Models\LeadScore;
use App\Modules\Pipelines\Models\Deal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Scores for tests. Real rows are written by `ScoreLeads`.
 *
 * @extends Factory<LeadScore>
 */
class LeadScoreFactory extends Factory
{
    /**
     * @var class-string<LeadScore>
     */
    protected $model = LeadScore::class;

    /**
     * Define the model's default state: a cold lead without points.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'deal_id' => Deal::factory(),
            'score' => 0,
            'band' => 'cold',
            'reasons' => [],
            'alerted_at' => null,
            'scored_at' => now(),
        ];
    }
}
