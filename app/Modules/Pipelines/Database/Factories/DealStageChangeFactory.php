<?php

namespace App\Modules\Pipelines\Database\Factories;

use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\DealStageChange;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Stage history rows for tests. Real rows are written by Pipelines' Actions.
 *
 * @extends Factory<DealStageChange>
 */
class DealStageChangeFactory extends Factory
{
    /**
     * @var class-string<DealStageChange>
     */
    protected $model = DealStageChange::class;

    /**
     * Define the model's default state: the creation row of a new deal.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'deal_id' => Deal::factory(),
            'from_stage_id' => null,
            'to_stage_id' => fn (array $attributes): int => Deal::query()->withTrashed()->findOrFail((int) $attributes['deal_id'])->stage_id,
            'changed_by' => null,
            'changed_at' => now(),
        ];
    }
}
