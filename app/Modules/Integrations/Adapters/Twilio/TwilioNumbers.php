<?php

namespace App\Modules\Integrations\Adapters\Twilio;

use App\Modules\Integrations\Models\IntegrationConnection;

/**
 * The numbers and names an administrator entered for Twilio, and what the
 * numbers in its calls and messages look like.
 */
final class TwilioNumbers
{
    private const string E164 = '/^\+[1-9]\d{6,14}$/D';

    /**
     * Up to 11 letters, digits, spaces and a few signs, with at least one letter.
     */
    private const string NAME = '/^(?=.*[A-Za-z])[A-Za-z0-9 _+&-]{1,11}$/D';

    /**
     * What SMS come from; null when the client sends none.
     */
    public static function smsSender(IntegrationConnection $connection): ?string
    {
        $entered = trim((string) ($connection->settings['sms_sender'] ?? ''));

        return $entered === '' ? null : (self::number($entered) ?? $entered);
    }

    public static function isValidSender(string $sender): bool
    {
        return self::number($sender) !== null || preg_match(self::NAME, $sender) === 1;
    }

    /**
     * What customers see when they are called; null when the client makes no calls.
     */
    public static function caller(IntegrationConnection $connection): ?string
    {
        return self::number((string) ($connection->settings['phone_number'] ?? ''));
    }

    /**
     * In E.164 form; null for anything else, such as a hidden number.
     */
    public static function number(mixed $entered): ?string
    {
        $number = is_string($entered) ? (string) preg_replace('/[\s().-]/', '', $entered) : '';

        return preg_match(self::E164, $number) === 1 ? $number : null;
    }
}
