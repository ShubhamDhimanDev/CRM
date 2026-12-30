<?php

namespace App\Modules\Accounting\Enums;

/**
 * What a link names in the accounting system (DES-0035).
 */
enum LinkType: string
{
    case Contact = 'contact';
    case Company = 'company';
    case Invoice = 'invoice';
    case CreditNote = 'credit_note';

    /**
     * A credit note set against its invoice; the record is the credit note.
     */
    case Allocation = 'allocation';
    case Payment = 'payment';

    /**
     * Money given back out of a credit note; the part is the credit note.
     */
    case Refund = 'refund';
}
