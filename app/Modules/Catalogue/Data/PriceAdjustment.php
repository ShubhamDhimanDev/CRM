<?php

namespace App\Modules\Catalogue\Data;

use App\Modules\Catalogue\Enums\PriceOperation;
use App\Modules\Catalogue\Enums\PriceTarget;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;

/**
 * What a bulk price change does to one price (DES-0009 "Catalogue", #38).
 */
final readonly class PriceAdjustment
{
    /**
     * @param  numeric-string  $value  A percentage or an amount, which may be negative, or the new price
     */
    public function __construct(
        public PriceTarget $target,
        public PriceOperation $operation,
        public string $value,
    ) {}

    /**
     * The new price. A percentage or an amount gives whole minor units; a
     * fixed price keeps its up to four decimals. Null when there is no price
     * to change, or the result is below zero or too large: such an item
     * keeps its price.
     */
    public function newPrice(?Money $price, Currency $currency): ?Money
    {
        if ($this->operation === PriceOperation::Set) {
            return Money::of($this->value);
        }

        if ($price === null) {
            return null;
        }

        $new = $price
            ->plus($this->operation === PriceOperation::Percent ? $price->percent($this->value) : Money::of($this->value))
            ->rounded($currency);

        return $new->isNegative() || ! $new->isStorable() ? null : $new;
    }
}
