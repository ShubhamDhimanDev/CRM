<?php

namespace App\Modules\Catalogue\Data;

/**
 * Checked lines with their totals, ready to store or to show.
 */
final readonly class PricedDocument
{
    /**
     * @param  list<array{id: int|null, columns: array{quantity: string, cost_price: string|null, ...<string, mixed>}}>  $lines  The id of the line to change, null for a new one
     */
    public function __construct(
        public array $lines,
        public DocumentTotals $totals,
    ) {}
}
