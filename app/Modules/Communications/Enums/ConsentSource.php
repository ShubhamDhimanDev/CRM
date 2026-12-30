<?php

namespace App\Modules\Communications\Enums;

/**
 * How the CRM learned that a customer agreed to marketing emails (DES-0033).
 */
enum ConsentSource: string
{
    case Staff = 'staff';

    case Form = 'form';

    case Import = 'import';

    public function label(): string
    {
        return match ($this) {
            self::Staff => 'Entered by staff',
            self::Form => 'Website form',
            self::Import => 'Imported file',
        };
    }
}
