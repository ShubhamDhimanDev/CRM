<?php

namespace App\Modules\Catalogue\Data;

use App\Modules\Platform\Data\Money;

/**
 * What a document charges at one tax rate.
 */
final readonly class DocumentTaxTotal
{
    public function __construct(
        public DocumentTaxRate $rate,
        public Money $net,
        public Money $tax,
    ) {}

    /**
     * The tax of a stored document at each rate, in the order the rates first
     * appear.
     *
     * @param  iterable<PrintableLine>  $lines
     * @return list<self>
     */
    public static function ofLines(iterable $lines): array
    {
        $totals = [];

        foreach ($lines as $line) {
            $key = "{$line->taxRate->key}:{$line->taxRate->percent}";
            $before = $totals[$key] ?? new self($line->taxRate, Money::zero(), Money::zero());
            $totals[$key] = new self($before->rate, $before->net->plus($line->net), $before->tax->plus($line->tax));
        }

        return array_values($totals);
    }

    /**
     * @return array{name: string, percent: string, net: string, tax: string}
     */
    public function toArray(): array
    {
        return ['name' => $this->rate->name, 'percent' => $this->rate->percent, 'net' => $this->net->storageValue(), 'tax' => $this->tax->storageValue()];
    }
}
