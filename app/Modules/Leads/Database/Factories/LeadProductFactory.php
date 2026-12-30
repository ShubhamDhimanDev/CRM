<?php

namespace App\Modules\Leads\Database\Factories;

use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Leads\Models\LeadProduct;
use App\Modules\Pipelines\Models\Deal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Products customers asked about, for tests and demo data.
 *
 * @extends Factory<LeadProduct>
 */
class LeadProductFactory extends Factory
{
    /**
     * @var class-string<LeadProduct>
     */
    protected $model = LeadProduct::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'deal_id' => Deal::factory(),
            'catalogue_item_id' => CatalogueItem::factory(),
            'name' => fake()->words(3, true),
            'created_at' => now(),
        ];
    }

    /**
     * One that is not in the catalogue.
     */
    public function unknown(string $name): static
    {
        return $this->state(fn (): array => ['catalogue_item_id' => null, 'name' => $name]);
    }
}
