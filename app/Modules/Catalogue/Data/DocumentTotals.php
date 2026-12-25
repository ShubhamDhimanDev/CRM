<?php

namespace App\Modules\Catalogue\Data;

use App\Modules\Platform\Data\Money;

/**
 * The amounts of a document. The lines, and the tax rates, always add up to
 * the totals (DES-0009 M6).
 */
final readonly class DocumentTotals
{
    /**
     * @param  list<DocumentLineTotals>  $lines  In the order of the input
     * @param  list<DocumentTaxTotal>  $taxes  In the order the rates first appear
     * @param  Money  $subtotal  The lines before any discount, in the document's price basis
     * @param  Money  $discountTotal  Line discounts and document discount together
     */
    public function __construct(
        public array $lines,
        public array $taxes,
        public Money $subtotal,
        public Money $discountTotal,
        public Money $netTotal,
        public Money $taxTotal,
        public Money $total,
    ) {}

    /**
     * As the browser gets them, for a preview.
     *
     * @return array{lines: list<array<string, string>>, totals: array{subtotal: string, discountTotal: string, netTotal: string, taxTotal: string, total: string, taxes: list<array<string, string>>}}
     */
    public function toArray(): array
    {
        return [
            'lines' => array_map(fn (DocumentLineTotals $line): array => [
                'subtotal' => $line->subtotal->storageValue(),
                'discount' => $line->discount->storageValue(),
                'net' => $line->net->storageValue(),
                'tax' => $line->tax->storageValue(),
                'total' => $line->total->storageValue(),
            ], $this->lines),
            'totals' => [
                'subtotal' => $this->subtotal->storageValue(),
                'discountTotal' => $this->discountTotal->storageValue(),
                'netTotal' => $this->netTotal->storageValue(),
                'taxTotal' => $this->taxTotal->storageValue(),
                'total' => $this->total->storageValue(),
                'taxes' => array_map(fn (DocumentTaxTotal $tax): array => $tax->toArray(), $this->taxes),
            ],
        ];
    }
}
