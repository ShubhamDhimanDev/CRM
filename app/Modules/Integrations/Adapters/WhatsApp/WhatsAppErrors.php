<?php

namespace App\Modules\Integrations\Adapters\WhatsApp;

/**
 * WhatsApp's error codes in words for staff (DES-0036). Meta's own texts are
 * not passed on, as they can quote the message.
 */
class WhatsAppErrors
{
    /**
     * Too many messages for a moment: sent again later.
     */
    private const array TEMPORARY = ['4', '80007', '130429', '131056', '133016'];

    public static function isTemporary(?string $code): bool
    {
        return in_array($code, self::TEMPORARY, true);
    }

    public static function message(?string $code): string
    {
        return match ($code) {
            '131047' => __('The customer last wrote more than 24 hours ago. Send a template instead.'),
            '131026' => __('WhatsApp could not deliver it. The number may not use WhatsApp, or the customer has an old version.'),
            '131049' => __('Meta did not deliver it, to keep customers from getting too many marketing messages. Try again in a day.'),
            '131050' => __('The customer does not want marketing messages from you.'),
            '131042' => __('Meta wants a payment method for this account. Add one in the WhatsApp Manager.'),
            '131031', '368' => __('Meta has locked the WhatsApp account. Look in the WhatsApp Manager.'),
            '131048' => __('Meta limits the messages of this number, because customers blocked or reported them. Look in the WhatsApp Manager.'),
            '131030' => __('This is a test number. Add the customer to its list of recipients at Meta first.'),
            '132000', '132012', '132018' => __('The values do not fit the template.'),
            '132001', '132007', '132015', '132016' => __('Meta does not allow this template any more. Choose another one.'),
            null => __('WhatsApp did not take the message.'),
            default => __('WhatsApp did not take the message (error :code).', ['code' => $code]),
        };
    }
}
