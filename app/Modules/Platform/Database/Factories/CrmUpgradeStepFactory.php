<?php

namespace App\Modules\Platform\Database\Factories;

use App\Modules\Platform\Models\CrmUpgradeStep;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Upgrade steps that have run, for tests. Real rows are written by
 * `crm:install` and `crm:upgrade` only.
 *
 * @extends Factory<CrmUpgradeStep>
 */
class CrmUpgradeStepFactory extends Factory
{
    /**
     * @var class-string<CrmUpgradeStep>
     */
    protected $model = CrmUpgradeStep::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'step' => 'testing.1.0.0.'.fake()->unique()->slug(2),
            'version' => '1.0.0',
            'ran_at' => CarbonImmutable::now('UTC'),
        ];
    }
}
