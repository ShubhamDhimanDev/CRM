<?php

namespace App\Modules\Billing\MergeFields;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Queries\InvoiceStates;
use App\Modules\Communications\Contracts\MergeFieldProvider;
use App\Modules\Communications\Data\MergeField;
use App\Modules\Communications\Enums\MergeFieldType;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Models\PublicLink;
use InvalidArgumentException;

/**
 * The merge fields `invoice.*` (DES-0011). The address is that of the active
 * public link, which issuing the invoice makes.
 */
class InvoiceMergeFields implements MergeFieldProvider
{
    public function __construct(private readonly InvoiceStates $states) {}

    public static function namespace(): string
    {
        return 'invoice';
    }

    public static function fields(): array
    {
        return [
            new MergeField('number', 'Invoice number'),
            new MergeField('status', 'Status'),
            new MergeField('total', 'Total', MergeFieldType::Money),
            new MergeField('amount_paid', 'Paid so far', MergeFieldType::Money),
            new MergeField('balance_due', 'Still to pay', MergeFieldType::Money),
            new MergeField('issue_date', 'Invoice date', MergeFieldType::Date),
            new MergeField('due_date', 'Due date', MergeFieldType::Date),
            new MergeField('view_url', 'Link to view the invoice', MergeFieldType::Url),
        ];
    }

    public static function recordClass(): ?string
    {
        return Invoice::class;
    }

    public function values(?object $record): array
    {
        if (! $record instanceof Invoice) {
            throw new InvalidArgumentException('The merge fields [invoice] need a Invoice.');
        }

        return [
            'number' => $record->number,
            'status' => $this->states->label($record),
            'total' => $record->total,
            'amount_paid' => $record->amount_paid,
            'balance_due' => $record->balance_due,
            'issue_date' => $record->issue_date,
            'due_date' => $record->due_date,
            'view_url' => PublicLink::query()->for($record, Invoice::LINK_PURPOSE)->active()->latest('id')->first()?->url(),
        ];
    }

    public function samples(): array
    {
        return [
            'number' => 'INV-00042',
            'status' => __('Sent'),
            'total' => Money::of(1375),
            'amount_paid' => Money::of(500),
            'balance_due' => Money::of(875),
            'issue_date' => now(),
            'due_date' => now()->addDays(14),
            'view_url' => url('/p/example'),
        ];
    }
}
