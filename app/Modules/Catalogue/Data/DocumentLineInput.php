<?php

namespace App\Modules\Catalogue\Data;

/**
 * A line to calculate. Numbers are decimal strings, never floats.
 */
final readonly class DocumentLineInput
{
    public function __construct(
        public string $quantity,
        public string $unitPrice,
        public DocumentTaxRate $taxRate,
        public ?DocumentDiscount $discount = null,
    ) {}
}
