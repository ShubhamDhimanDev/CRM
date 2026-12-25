<?php

namespace App\Modules\Payments\Enums;

/**
 * How a customer paid (DES-0011 "Payments"). `online` comes from a gateway;
 * the others are entered by hand.
 */
enum PaymentMethod: string
{
    case Online = 'online';
    case BankTransfer = 'bank_transfer';
    case Cash = 'cash';
    case CardTerminal = 'card_terminal';
    case Cheque = 'cheque';
    case Other = 'other';

    /**
     * The ways a person can enter.
     *
     * @return non-empty-list<self>
     */
    public static function manual(): array
    {
        return [self::BankTransfer, self::Cash, self::CardTerminal, self::Cheque, self::Other];
    }

    public function label(): string
    {
        return match ($this) {
            self::Online => 'Online',
            self::BankTransfer => 'Bank transfer',
            self::Cash => 'Cash',
            self::CardTerminal => 'Card terminal',
            self::Cheque => 'Cheque',
            self::Other => 'Other',
        };
    }
}
