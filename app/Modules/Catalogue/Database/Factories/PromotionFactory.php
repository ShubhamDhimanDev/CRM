<?php

namespace App\Modules\Catalogue\Database\Factories;

use App\Modules\Catalogue\Enums\PromotionKind;
use App\Modules\Catalogue\Enums\PromotionScope;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Models\Promotion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Promotions for tests and demo data; buy 4, pay for 3 unless said otherwise.
 *
 * @extends Factory<Promotion>
 */
class PromotionFactory extends Factory
{
    /**
     * @var class-string<Promotion>
     */
    protected $model = Promotion::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Buy 4, pay for 3',
            'kind' => PromotionKind::BuyPay,
            'buy_quantity' => 4,
            'pay_quantity' => 3,
            'scope' => PromotionScope::All,
            'starts_on' => now()->subDays(7)->toDateString(),
            'ends_on' => null,
            'is_active' => true,
        ];
    }

    public function amountOff(string $amount): static
    {
        return $this->state(fn (): array => ['name' => 'Money off', 'kind' => PromotionKind::AmountOff, 'amount_off' => $amount, 'buy_quantity' => null, 'pay_quantity' => null]);
    }

    public function firstOrder(string $percent): static
    {
        return $this->state(fn (): array => ['name' => 'New customer', 'kind' => PromotionKind::FirstOrder, 'percent' => $percent, 'buy_quantity' => null, 'pay_quantity' => null]);
    }

    public function forItem(CatalogueItem $item): static
    {
        return $this->state(fn (): array => ['scope' => PromotionScope::Items])
            ->afterCreating(fn (Promotion $promotion) => $promotion->items()->attach($item));
    }
}
