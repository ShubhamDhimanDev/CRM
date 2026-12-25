<?php

namespace App\Modules\Catalogue\Database\Factories;

use App\Modules\Catalogue\Enums\ItemType;
use App\Modules\Catalogue\Models\CatalogueItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Catalogue items for tests and demo data.
 *
 * @extends Factory<CatalogueItem>
 */
class CatalogueItemFactory extends Factory
{
    /**
     * @var class-string<CatalogueItem>
     */
    protected $model = CatalogueItem::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => ItemType::Product,
            'sku' => fake()->unique()->bothify('??-#####'),
            'name' => fake()->words(3, true),
            'unit' => 'each',
            'cost_price' => '40.0000',
            'sell_price' => '99.0000',
            'is_active' => true,
        ];
    }

    public function service(): static
    {
        return $this->state(fn (): array => ['type' => ItemType::Service, 'unit' => 'hour']);
    }

    public function priced(string $sell, ?string $cost = null): static
    {
        return $this->state(fn (): array => ['sell_price' => $sell, 'cost_price' => $cost]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }

    public function archived(): static
    {
        return $this->state(fn (): array => ['archived_at' => now()]);
    }
}
