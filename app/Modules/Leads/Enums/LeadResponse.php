<?php

namespace App\Modules\Leads\Enums;

/**
 * How a customer showed interest after their enquiry (DES-0021 "Scoring",
 * #18 "response").
 */
enum LeadResponse: string
{
    case Email = 'email';
    case Call = 'call';
    case Enquiry = 'enquiry';

    public function label(): string
    {
        return match ($this) {
            self::Email => 'Wrote an email',
            self::Call => 'Was reached by phone',
            self::Enquiry => 'Sent another enquiry',
        };
    }
}
