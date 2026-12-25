<?php

namespace App\Modules\Catalogue\Data;

use App\Modules\Platform\Data\Money;

/**
 * What a line that is already stored keeps when it is edited: an item or tax
 * rate that was archived meanwhile, and the cost price.
 */
final readonly class KeptDocumentLine
{
    public function __construct(
        public ?int $itemId,
        public ?Money $costPrice,
        public string $taxRateKey,
    ) {}
}
