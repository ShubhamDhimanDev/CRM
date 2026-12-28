<?php

namespace App\Modules\Billing\Documents;

use App\Modules\Billing\Models\CreditNote;
use App\Modules\Billing\Models\CreditNoteLine;
use App\Modules\Catalogue\Queries\DocumentFormatter;
use App\Modules\Platform\Contracts\DocumentBuilder;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Data\DocumentData;
use App\Modules\Platform\Data\DocumentSeller;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Data\RenderedDocument;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * What the PDF of a credit note prints (DES-0023 "GST"): who credits whom, on
 * which invoice, why, how much the price goes down and how much of that is
 * tax. Seller and customer come from its copies.
 */
class CreditNoteDocument implements DocumentBuilder
{
    public const string KEY = 'billing.credit_note';

    public function __construct(
        private readonly DocumentFormatter $formatter,
        private readonly MoneyFormatter $money,
    ) {}

    public static function key(): string
    {
        return self::KEY;
    }

    /**
     * The file name customers and staff see.
     */
    public static function fileName(CreditNote $creditNote): string
    {
        return (new RenderedDocument(self::KEY, $creditNote->id, $creditNote->title, $creditNote->number, ''))->fileName();
    }

    public function data(Model $record): DocumentData
    {
        if (! $record instanceof CreditNote) {
            throw new InvalidArgumentException('The document ['.self::KEY.'] needs a CreditNote.');
        }

        return new DocumentData(
            title: $record->title,
            number: $record->number,
            view: [
                'customer' => $this->formatter->addressee($record->customer),
                'dates' => $this->formatter->days([__('Date') => $record->issue_date]),
                'invoice' => [
                    ['label' => __('For invoice'), 'value' => (string) $record->invoice->number],
                    ...$this->formatter->days([__('Invoice date') => $record->invoice->issue_date]),
                ],
                'reason' => $record->reason,
                'lines' => array_values($record->lines->map(fn (CreditNoteLine $line): array => [
                    'description' => $line->description,
                    'sku' => $line->sku,
                    'taxRate' => $this->formatter->taxLabel($line->taxRate()),
                    'net' => $this->money->format($line->net),
                    'tax' => $this->money->format($line->tax),
                    'total' => $this->money->format($line->total),
                ])->all()),
                'net' => $this->money->format($record->net_total),
                'taxes' => $this->taxes($record),
                'total' => $this->money->format($record->total),
            ],
            seller: DocumentSeller::fromArray($record->seller),
        );
    }

    /**
     * The tax taken back at each rate.
     *
     * @return list<array{label: string, amount: string}>
     */
    private function taxes(CreditNote $creditNote): array
    {
        $sums = [];

        foreach ($creditNote->lines as $line) {
            $label = $this->formatter->taxLabel($line->taxRate());
            $sums[$label] = ($sums[$label] ?? Money::zero())->plus($line->tax);
        }

        return array_map(
            fn (string $label, Money $tax): array => ['label' => $label, 'amount' => $this->money->format($tax)],
            array_keys($sums),
            array_values($sums),
        );
    }
}
