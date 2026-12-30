<?php

namespace App\Modules\Integrations\Adapters\Twilio;

/**
 * Twilio's error codes that staff can do something about, in words.
 */
final class TwilioErrors
{
    public static function reason(?string $code): ?string
    {
        $reason = match ($code) {
            '21211', '21214', '21217' => 'The phone number is not valid.',
            '21408', '21215' => 'Twilio may not reach this country. Allow it under Geographic permissions in Twilio.',
            '21610' => 'The customer replied STOP, so Twilio sends no SMS to this number.',
            '21614', '30006' => 'The number is a landline or cannot get SMS.',
            '21606', '21659', '21212', '21210' => 'The number or name of the business cannot be used. Check it in Twilio and under Admin, Connections.',
            '21219', '21608' => 'A trial account of Twilio only reaches numbers that were confirmed there.',
            '30003' => 'The phone was switched off or out of reach.',
            '30004' => 'The number does not accept the message.',
            '30005' => 'The number does not exist.',
            '30007' => 'The phone company refused the message as unwanted.',
            default => null,
        };

        $translated = $reason === null ? null : __($reason);

        return is_string($translated) ? $translated : $reason;
    }
}
