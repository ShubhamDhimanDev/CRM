<?php

namespace App\Modules\Integrations\Adapters\Twilio;

/**
 * Twilio's instructions for a call or an SMS, in its XML.
 */
final class Twiml
{
    /**
     * The languages Twilio's standard voices read, of those the CRM knows.
     */
    private const array LANGUAGES = ['da-DK', 'de-DE', 'en-AU', 'en-CA', 'en-GB', 'en-IN', 'en-US', 'es-ES', 'es-MX', 'fi-FI', 'fr-CA', 'fr-FR', 'it-IT', 'ja-JP', 'nb-NO', 'nl-NL', 'pl-PL', 'pt-BR', 'pt-PT', 'sv-SE'];

    /**
     * Nothing to do.
     */
    public static function nothing(): string
    {
        return self::response('');
    }

    public static function hangUp(): string
    {
        return self::response('<Hangup/>');
    }

    /**
     * Rings all numbers at once and connects the first that picks up.
     *
     * @param  list<string>  $numbers
     * @param  string|null  $callerId  What they see; null for the number of who calls
     */
    public static function connect(array $numbers, string $resultUrl, int $seconds, ?string $callerId = null): string
    {
        return self::response(sprintf(
            '<Dial action="%s" timeout="%d" answerOnBridge="true"%s>%s</Dial>',
            self::escape($resultUrl),
            $seconds,
            $callerId === null ? '' : ' callerId="'.self::escape($callerId).'"',
            implode('', array_map(fn (string $number): string => '<Number>'.self::escape($number).'</Number>', $numbers)),
        ));
    }

    /**
     * @param  string  $locale  For example `en_AU`
     */
    public static function say(string $text, string $locale): string
    {
        $language = str_replace('_', '-', $locale);

        return self::response(sprintf(
            '<Say%s>%s</Say><Hangup/>',
            in_array($language, self::LANGUAGES, true) ? ' language="'.$language.'"' : '',
            self::escape($text),
        ));
    }

    private static function response(string $verbs): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><Response>'.$verbs.'</Response>';
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
