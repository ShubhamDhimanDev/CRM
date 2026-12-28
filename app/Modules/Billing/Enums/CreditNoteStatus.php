<?php

namespace App\Modules\Billing\Enums;

/**
 * Whether a credit note counts (DES-0023). There are no drafts.
 */
enum CreditNoteStatus: string
{
    case Issued = 'issued';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Issued => 'Issued',
            self::Void => 'Void',
        };
    }
}
