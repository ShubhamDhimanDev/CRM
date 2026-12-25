<?php

namespace App\Modules\Catalogue\Database\Factories;

use App\Models\User;
use App\Modules\Catalogue\Enums\PriceChangeStatus;
use App\Modules\Catalogue\Enums\PriceOperation;
use App\Modules\Catalogue\Enums\PriceTarget;
use App\Modules\Catalogue\Models\CataloguePriceChange;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Bulk price changes for tests.
 *
 * @extends Factory<CataloguePriceChange>
 */
class CataloguePriceChangeFactory extends Factory
{
    /**
     * @var class-string<CataloguePriceChange>
     */
    protected $model = CataloguePriceChange::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'filters' => ['filters' => [], 'search' => ''],
            'target' => PriceTarget::Sell,
            'operation' => PriceOperation::Percent,
            'value' => '5.0000',
            'status' => PriceChangeStatus::Queued,
            'processed_until_id' => 0,
            'total_count' => 0,
            'processed_count' => 0,
            'item_count' => 0,
            'started_by' => User::factory(),
        ];
    }

    public function completed(int $items = 10): static
    {
        return $this->state(fn (): array => ['status' => PriceChangeStatus::Completed, 'total_count' => $items, 'processed_count' => $items, 'item_count' => $items, 'started_at' => now()->subMinute(), 'finished_at' => now()]);
    }
}
