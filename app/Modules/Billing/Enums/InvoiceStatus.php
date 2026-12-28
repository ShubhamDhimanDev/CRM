<?php

namespace App\Modules\Billing\Enums;

/**
 * The stored status of an invoice (DES-0011 V5). "Viewed" and "Overdue" are
 * times on the invoice. `discarded` is a draft of the automatic trigger that
 * was thrown away; it stays hidden so that no second one is made (V12).
 * `credited` is an invoice that credit notes took back in full (DES-0023).
 */
enum InvoiceStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';
    case Sent = 'sent';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case Credited = 'credited';
    case Void = 'void';
    case Discarded = 'discarded';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Issued => 'Issued',
            self::Sent => 'Sent',
            self::PartiallyPaid => 'Partly paid',
            self::Paid => 'Paid',
            self::Credited => 'Credited',
            self::Void => 'Void',
            self::Discarded => 'Discarded',
        };
    }
}
