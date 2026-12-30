<?php

namespace App\Modules\Communications\Data;

/**
 * Reads the answer to "may we send you marketing emails?" from a form or a
 * file (DES-0033). Only a clear yes counts; anything else is no consent.
 */
final class ConsentAnswer
{
    private const array YES = ['1', 'true', 'yes', 'y', 'x', 'on', 'agree', 'agreed', 'i agree', 'opt in', 'opt-in', 'opted in', 'opted-in', 'subscribed'];

    public static function isYes(mixed $answer): bool
    {
        if (is_array($answer)) {
            return count($answer) === 1 && self::isYes(reset($answer));
        }

        return $answer === true || (is_scalar($answer) && in_array(mb_strtolower(trim((string) $answer)), self::YES, true));
    }
}
