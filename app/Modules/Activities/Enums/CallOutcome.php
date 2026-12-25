<?php

namespace App\Modules\Activities\Enums;

enum CallOutcome: string
{
    case Connected = 'connected';
    case NoAnswer = 'no_answer';
    case Voicemail = 'voicemail';
    case Busy = 'busy';
    case WrongNumber = 'wrong_number';

    public function label(): string
    {
        return match ($this) {
            self::Connected => __('Connected'),
            self::NoAnswer => __('No answer'),
            self::Voicemail => __('Left a voicemail'),
            self::Busy => __('Busy'),
            self::WrongNumber => __('Wrong number'),
        };
    }
}
