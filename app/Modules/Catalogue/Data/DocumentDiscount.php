<?php

namespace App\Modules\Catalogue\Data;

use App\Modules\Catalogue\Enums\DiscountType;

/**
 * A discount on a line or on a whole document (DES-0009 "Calculation").
 */
final readonly class DocumentDiscount
{
    /**
     * @param  string  $value  A decimal string: a percentage from 0 to 100, or an amount
     */
    public function __construct(
        public DiscountType $type,
        public string $value,
    ) {}
}
