<?php

namespace App\Modules\Billing\Enums;

/**
 * Where an invoice stands as people see it (DES-0011 "Displayed status"):
 * its status, with "viewed" and "overdue" from its times. Worked out by
 * `Queries\InvoiceStates`, never stored. The first that applies counts, in
 * the order of the cases.
 */
enum InvoiceState: string
{
    case Discarded = 'discarded';
    case Void = 'void';
    case Credited = 'credited';
    case Paid = 'paid';
    case Overdue = 'overdue';
    case PartiallyPaid = 'partially_paid';
    case Viewed = 'viewed';
    case Sent = 'sent';
    case Issued = 'issued';
    case Draft = 'draft';

    public function label(): string
    {
        return match ($this) {
            self::Overdue => 'Overdue',
            self::Viewed => 'Viewed',
            default => InvoiceStatus::from($this->value)->label(),
        };
    }
}
