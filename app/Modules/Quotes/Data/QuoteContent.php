<?php

namespace App\Modules\Quotes\Data;

use App\Modules\Catalogue\Data\DocumentDiscount;
use App\Modules\Catalogue\Data\DocumentLineContent;

/**
 * Everything the quote builder edits (DES-0009 "Quotes"). It replaces what
 * the draft holds, lines included.
 */
final readonly class QuoteContent
{
    /**
     * @param  list<DocumentLineContent>  $lines  In the order they print
     * @param  bool|null  $appliesPromotions  Null leaves the choice as it is
     */
    public function __construct(
        public array $lines = [],
        public ?DocumentDiscount $discount = null,
        public ?string $title = null,
        public ?string $intro = null,
        public ?string $terms = null,
        public ?bool $appliesPromotions = null,
    ) {}
}
