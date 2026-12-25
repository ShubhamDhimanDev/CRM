<?php

namespace App\Modules\Billing\Enums;

/**
 * When the CRM makes an invoice by itself (DES-0011 V1). "Job completed"
 * joins when the Scheduling module is built.
 */
enum InvoiceTrigger: string
{
    case DealWon = 'deal_won';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::DealWon => __('When a deal is won'),
            self::Manual => __('Only by hand'),
        };
    }
}
