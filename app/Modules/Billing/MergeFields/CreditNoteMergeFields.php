<?php

namespace App\Modules\Billing\MergeFields;

use App\Modules\Billing\Models\CreditNote;
use App\Modules\Communications\Contracts\MergeFieldProvider;
use App\Modules\Communications\Data\MergeField;
use App\Modules\Communications\Enums\MergeFieldType;
use App\Modules\Platform\Data\Money;
use InvalidArgumentException;

/**
 * The merge fields `credit_note.*` (DES-0023).
 */
class CreditNoteMergeFields implements MergeFieldProvider
{
    public static function namespace(): string
    {
        return 'credit_note';
    }

    public static function fields(): array
    {
        return [
            new MergeField('title', 'Title, such as Credit note'),
            new MergeField('number', 'Credit note number'),
            new MergeField('total', 'Amount credited', MergeFieldType::Money),
            new MergeField('tax_total', 'Tax in it', MergeFieldType::Money),
            new MergeField('reason', 'Reason'),
            new MergeField('issue_date', 'Date', MergeFieldType::Date),
        ];
    }

    public static function recordClass(): ?string
    {
        return CreditNote::class;
    }

    public function values(?object $record): array
    {
        if (! $record instanceof CreditNote) {
            throw new InvalidArgumentException('The merge fields [credit_note] need a CreditNote.');
        }

        return [
            'title' => $record->title,
            'number' => $record->number,
            'total' => $record->total,
            'tax_total' => $record->tax_total,
            'reason' => $record->reason,
            'issue_date' => $record->issue_date,
        ];
    }

    public function samples(): array
    {
        return [
            'title' => __('Credit note'),
            'number' => 'CN-00007',
            'total' => Money::of(110),
            'tax_total' => Money::of(10),
            'reason' => __('One item was returned'),
            'issue_date' => now(),
        ];
    }
}
