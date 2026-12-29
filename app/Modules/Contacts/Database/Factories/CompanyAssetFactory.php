<?php

namespace App\Modules\Contacts\Database\Factories;

use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\CompanyAsset;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompanyAsset>
 */
class CompanyAssetFactory extends Factory
{
    /**
     * @var class-string<CompanyAsset>
     */
    protected $model = CompanyAsset::class;

    /**
     * Define the model's default state: something in use.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'identifier' => fake()->unique()->bothify('???###'),
            'name' => fake()->words(2, true),
        ];
    }

    public function archived(): static
    {
        return $this->state(fn (): array => ['archived_at' => now()]);
    }
}
