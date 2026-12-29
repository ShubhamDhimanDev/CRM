<?php

namespace App\Modules\Catalogue\Enums;

/**
 * What a promotion gives (DES-0027, #40).
 */
enum PromotionKind: string
{
    /** Buy 4, pay for 3. */
    case BuyPay = 'buy_pay';
    case AmountOff = 'amount_off';
    /** A percentage off the whole quote for a new customer. */
    case FirstOrder = 'first_order';

    public function label(): string
    {
        return match ($this) {
            self::BuyPay => 'Buy more, pay for fewer',
            self::AmountOff => 'Amount off each',
            self::FirstOrder => 'Percentage off a first order',
        };
    }
}
