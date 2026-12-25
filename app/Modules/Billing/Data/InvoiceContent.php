<?php

namespace App\Modules\Billing\Data;

use App\Modules\Catalogue\Data\DocumentDiscount;
use App\Modules\Catalogue\Data\DocumentLineContent;

/**
 * Everything one edits on an invoice draft (DES-0011). It replaces what the
 * draft holds, lines included.
 */
final readonly class InvoiceContent
{
    /**
     * @param  list<DocumentLineContent>  $lines  In the order they print
     */
    public function __construct(
        public array $lines = [],
        public ?DocumentDiscount $discount = null,
        public ?string $notes = null,
    ) {}
}
