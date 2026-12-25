<?php

namespace App\Modules\Payments\Enums;

/**
 * Where a visit to the gateway's payment page stands (DES-0011 "Payments").
 */
enum CheckoutStatus: string
{
    case Pending = 'pending';
    case Open = 'open';

    /**
     * The customer has paid, but the money takes days, as with a direct debit.
     */
    case Processing = 'processing';
    case Completed = 'completed';
    case Expired = 'expired';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Starting',
            self::Open => 'Open',
            self::Processing => 'Processing',
            self::Completed => 'Completed',
            self::Expired => 'Expired',
            self::Failed => 'Failed',
        };
    }
}
