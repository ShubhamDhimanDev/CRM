<?php

namespace App\Modules\Integrations\Adapters\Postmark;

/**
 * Postmark's error codes and kinds of bounces in words for staff (DES-0039).
 */
final class PostmarkErrors
{
    /**
     * Bounces after which the email did not arrive. The others are about an
     * email that is still tried (`Transient`) or arrived, such as an automatic
     * reply.
     */
    private const array FINAL_BOUNCES = [
        'HardBounce', 'BadEmailAddress', 'SoftBounce', 'DnsError', 'SpamNotification', 'Blocked', 'DMARCPolicy',
        'VirusNotification', 'ManuallyDeactivated', 'Unconfirmed', 'SMTPApiError', 'TemplateRenderingFailed', 'Unknown',
    ];

    /**
     * Why Postmark refused an email; null for a code nobody can act on.
     */
    public static function reason(?string $code): ?string
    {
        $reason = match ($code) {
            '10' => 'Postmark does not accept the server API token.',
            '300' => 'Postmark refused the email. The address of the customer may be wrong, or the attachments too large.',
            '400', '401' => 'The sender address is not confirmed in Postmark.',
            '406' => 'Postmark sends nothing to this address any more, because an email came back or was marked as spam, or the customer unsubscribed.',
            '412' => 'Postmark has not approved the account yet, so it only sends to addresses of your own domain.',
            '413' => 'Postmark has not approved the account for sending.',
            '1235', '1236' => 'The broadcast stream does not exist in Postmark.',
            default => null,
        };

        $translated = $reason === null ? null : __($reason);

        return is_string($translated) ? $translated : $reason;
    }

    public static function isFinalBounce(string $type): bool
    {
        return in_array($type, self::FINAL_BOUNCES, true);
    }

    public static function bounceReason(string $type): string
    {
        return match ($type) {
            'HardBounce' => __('The mailbox does not exist or takes no email.'),
            'BadEmailAddress' => __('The email address is not valid.'),
            'SoftBounce' => __('The mailbox is full or out of order.'),
            'DnsError' => __('The domain of the address could not be found.'),
            'SpamNotification', 'Blocked', 'DMARCPolicy', 'VirusNotification' => __('The mail server of the customer blocked the email.'),
            default => __('The email came back.'),
        };
    }
}
