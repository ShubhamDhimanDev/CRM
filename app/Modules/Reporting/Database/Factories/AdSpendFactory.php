<?php

namespace App\Modules\Reporting\Database\Factories;

use App\Modules\Reporting\Models\AdSpend;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Ad spend for tests and demo data.
 *
 * @extends Factory<AdSpend>
 */
class AdSpendFactory extends Factory
{
    /**
     * @var class-string<AdSpend>
     */
    protected $model = AdSpend::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'first_day' => now()->startOfMonth()->toDateString(),
            'last_day' => now()->endOfMonth()->toDateString(),
            'channel' => 'paid_search',
            'campaign' => fake()->unique()->words(3, true),
            'amount' => '100.0000',
        ];
    }

    public function over(string $firstDay, string $lastDay): static
    {
        return $this->state(fn (): array => ['first_day' => $firstDay, 'last_day' => $lastDay]);
    }

    public function withoutCampaign(): static
    {
        return $this->state(fn (): array => ['campaign' => null]);
    }
}
