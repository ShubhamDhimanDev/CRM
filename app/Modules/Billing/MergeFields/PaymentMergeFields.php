<?php

namespace App\Modules\Billing\MergeFields;

use App\Modules\Billing\Data\ReceivedPayment;
use App\Modules\Communications\Contracts\MergeFieldProvider;
use App\Modules\Communications\Data\MergeField;
use App\Modules\Communications\Enums\MergeFieldType;
use App\Modules\Platform\Data\Money;
use InvalidArgumentException;

/**
 * The merge fields `payment.*` of a receipt (DES-0011).
 */
class PaymentMergeFields implements MergeFieldProvider
{
    public static function namespace(): string
    {
        return 'payment';
    }

    public static function fields(): array
    {
        return [
            new MergeField('amount', 'Amount received', MergeFieldType::Money),
            new MergeField('date', 'Payment date', MergeFieldType::Date),
            new MergeField('method', 'Payment method'),
            new MergeField('reference', 'Payment reference'),
        ];
    }

    public static function recordClass(): ?string
    {
        return ReceivedPayment::class;
    }

    public function values(?object $record): array
    {
        if (! $record instanceof ReceivedPayment) {
            throw new InvalidArgumentException('The merge fields [payment] need a ReceivedPayment.');
        }

        return [
            'amount' => $record->amount,
            'date' => $record->paidAt,
            'method' => $record->method,
            'reference' => $record->reference,
        ];
    }

    public function samples(): array
    {
        return [
            'amount' => Money::of(500),
            'date' => now(),
            'method' => 'Bank transfer',
            'reference' => 'REF-123',
        ];
    }
}
