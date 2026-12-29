<?php

namespace App\Modules\Catalogue\Data;

/**
 * A line of a quote or invoice as entered. Numbers are decimal strings, never floats.
 */
final readonly class DocumentLineContent
{
    /**
     * @param  int|null  $id  The line it changes; null for a new line
     * @param  int|null  $itemId  Null for a line written by hand
     * @param  string|null  $taxRateKey  Null means the rate of the item, else the default rate
     * @param  bool  $includesCost  False for a user who may not see cost prices: the line keeps its cost, a new one takes that of the item
     */
    public function __construct(
        public string $description,
        public string $quantity,
        public string $unitPrice,
        public ?int $id = null,
        public ?int $itemId = null,
        public ?string $sku = null,
        public ?string $unit = null,
        public ?string $taxRateKey = null,
        public ?DocumentDiscount $discount = null,
        public bool $includesCost = false,
        public ?string $costPrice = null,
    ) {}

    public function withDiscount(DocumentDiscount $discount): self
    {
        return new self(...[...get_object_vars($this), 'discount' => $discount]);
    }
}
