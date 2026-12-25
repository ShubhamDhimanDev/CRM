<?php

namespace App\Modules\Payments\Enums;

/**
 * What became of a payment (DES-0011 "Payments"). Only `succeeded` counts
 * towards the balance.
 */
enum PaymentStatus: string
{
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Reversed = 'reversed';

    public function label(): string
    {
        return match ($this) {
            self::Succeeded => 'Received',
            self::Failed => 'Failed',
            self::Reversed => 'Reversed',
        };
    }
}
