<?php

namespace App\Modules\Communications\Enums;

/**
 * How a customer message is sent (DES-0008 "Templates and merge fields").
 */
enum ChannelType: string
{
    case Email = 'email';
    case Sms = 'sms';

    public function label(): string
    {
        return match ($this) {
            self::Email => 'Email',
            self::Sms => 'SMS',
        };
    }
}
