<?php

namespace App\Modules\Billing\Enums;

/**
 * When the CRM makes an invoice by itself (DES-0011 V1). "Job completed" is
 * offered while the Scheduling module is on.
 */
enum InvoiceTrigger: string
{
    case DealWon = 'deal_won';
    case JobCompleted = 'job_completed';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::DealWon => __('When a deal is won'),
            self::JobCompleted => __('When a booked job is done'),
            self::Manual => __('Only by hand'),
        };
    }
}
