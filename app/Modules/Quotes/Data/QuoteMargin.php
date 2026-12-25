<?php

namespace App\Modules\Quotes\Data;

use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;

/**
 * What a quote earns: its total without tax less the cost of its lines.
 * Cost prices are without tax. Only for users with
 * `catalogue.item.view_cost`, and never for customers.
 */
final readonly class QuoteMargin
{
    /**
     * @param  int  $linesWithoutCost  How many lines have no cost price, which makes the margin look better than it is
     */
    public function __construct(
        public Money $cost,
        public Money $margin,
        public ?string $percent,
        public int $linesWithoutCost,
    ) {}

    /**
     * @param  list<array{quantity: numeric-string, cost: Money|null}>  $lines
     */
    public static function of(Money $netTotal, array $lines, Currency $currency): self
    {
        $cost = Money::zero();
        $without = 0;

        foreach ($lines as $line) {
            if ($line['cost'] === null) {
                $without++;

                continue;
            }

            $cost = $cost->plus($line['cost']->times($line['quantity']));
        }

        $cost = $cost->rounded($currency);
        $margin = $netTotal->minus($cost);

        return new self(
            cost: $cost,
            margin: $margin,
            percent: $netTotal->isZero() ? null : (string) $margin->amount->mul(100)->div($netTotal->amount, 6)->round(1),
            linesWithoutCost: $without,
        );
    }

    /**
     * @return array{cost: string, margin: string, percent: string|null, linesWithoutCost: int}
     */
    public function toArray(): array
    {
        return [
            'cost' => $this->cost->storageValue(),
            'margin' => $this->margin->storageValue(),
            'percent' => $this->percent,
            'linesWithoutCost' => $this->linesWithoutCost,
        ];
    }
}
