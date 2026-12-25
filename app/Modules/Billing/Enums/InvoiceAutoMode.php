<?php

namespace App\Modules\Billing\Enums;

/**
 * What happens to an invoice the CRM made by itself (DES-0011 V2). One that
 * needs a review always stays a draft (V4).
 */
enum InvoiceAutoMode: string
{
    case Draft = 'draft';
    case Issue = 'issue';
    case IssueAndSend = 'issue_and_send';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Keep it as a draft'),
            self::Issue => __('Issue it'),
            self::IssueAndSend => __('Issue it and send it to the customer'),
        };
    }
}
