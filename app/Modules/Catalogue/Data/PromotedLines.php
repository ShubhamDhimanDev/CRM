<?php

namespace App\Modules\Catalogue\Data;

use App\Modules\Catalogue\Models\Promotion;

/**
 * Lines with the discounts of the promotions that apply to them.
 */
final readonly class PromotedLines
{
    /**
     * @param  list<DocumentLineContent>  $lines
     * @param  array<int, Promotion>  $promotions  By the position of the line
     */
    public function __construct(
        public array $lines,
        public array $promotions,
    ) {}
}
