<?php

namespace App\Modules\Billing\Documents;

use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceLine;
use App\Modules\Catalogue\Data\PrintableLine;
use App\Modules\Catalogue\Queries\DocumentFormatter;
use App\Modules\Platform\Contracts\DocumentBuilder;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\DocumentData;
use App\Modules\Platform\Data\DocumentSeller;
use App\Modules\Platform\Data\Money;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * What the PDF of an invoice prints (DES-0011 "Tax invoice content"). Seller,
 * customer and terms come from the copies on the invoice, never from the
 * settings or the contact. Customers read it: cost prices never belong here.
 * A draft says that it is one.
 */
class InvoiceDocument implements DocumentBuilder
{
    public const string KEY = 'billing.invoice';

    public function __construct(
        private readonly DocumentFormatter $formatter,
        private readonly MoneyFormatter $money,
    ) {}

    public static function key(): string
    {
        return self::KEY;
    }

    public function data(Model $record): DocumentData
    {
        if (! $record instanceof Invoice || $record->seller === null || $record->customer === null) {
            throw new InvalidArgumentException('The document ['.self::KEY.'] needs an Invoice with the copies of seller and customer.');
        }

        $title = $record->title ?? __('Invoice');

        return new DocumentData(
            title: $record->status === InvoiceStatus::Draft ? __('Draft: :title', ['title' => $title]) : $title,
            number: $record->number,
            view: [
                'customer' => $this->formatter->addressee($record->customer),
                'dates' => $this->formatter->days([__('Invoice date') => $record->issue_date, __('Due date') => $record->due_date]),
                'details' => $this->labelled($record->customer['details'] ?? null),
                ...$this->formatter->content(
                    lines: array_values($record->lines->map(fn (InvoiceLine $line): PrintableLine => $line->printable())->all()),
                    currency: Currency::of($record->currency),
                    pricesIncludeTax: $record->prices_include_tax,
                    subtotal: $record->subtotal,
                    discountTotal: $record->discount_total,
                    netTotal: $record->net_total,
                    total: $record->total,
                ),
                'paid' => [
                    ...$this->unlessZero(__('Credited'), Money::zero()->minus($record->credited_total)),
                    ...$this->unlessZero(__('Paid'), Money::zero()->minus($record->amount_paid)),
                    ...$this->unlessZero(__('Refunded'), $record->refunded_total->minus($record->uncreditedRefunds())),
                    ['label' => __('Balance due'), 'amount' => $this->money->format($record->balance_due)],
                ],
                'notes' => $record->notes,
                'terms' => $this->text($record->seller, 'terms_text'),
                'bankDetails' => $this->labelled($record->seller['bank_details'] ?? null),
                'invoiceFooter' => $this->text($record->seller, 'invoice_footer'),
            ],
            seller: DocumentSeller::fromArray($record->seller),
        );
    }

    /**
     * @return list<array{label: string, amount: string}>
     */
    private function unlessZero(string $label, Money $amount): array
    {
        return $amount->isZero() ? [] : [['label' => $label, 'amount' => $this->money->format($amount)]];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function text(array $values, string $key): ?string
    {
        return is_string($value = $values[$key] ?? null) && $value !== '' ? $value : null;
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    private function labelled(mixed $values): array
    {
        $rows = [];

        foreach (is_array($values) ? $values : [] as $row) {
            if (is_array($row) && is_string($row['label'] ?? null) && is_string($row['value'] ?? null)) {
                $rows[] = ['label' => $row['label'], 'value' => $row['value']];
            }
        }

        return $rows;
    }
}
