<?php

namespace App\Modules\Platform\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells an active Owner that the bank details printed on invoices changed
 * (DES-0002 amendment 2026-12-14, P10).
 *
 * Mail only, sent from the queued `Listeners\SendBankDetailsChangedAlert`.
 * Values are masked to their last 4 characters: mail is stored and forwarded
 * outside the install, and the full values stay in the audit log and on the
 * admin page, both behind permissions. Every text that users typed (names,
 * labels) is escaped, so it cannot add Markdown links to the mail.
 */
class BankDetailsChanged extends Notification
{
    /**
     * Shown in place of a value, followed by its last 4 characters.
     */
    public const string MASK = '…';

    /**
     * @param  list<string>  $changes  One readable line per added, removed or changed entry, values masked
     */
    public function __construct(
        public string $brandName,
        public string $changedBy,
        public string $changedAt,
        public ?string $ipAddress,
        public array $changes,
        public string $reviewUrl,
        public ?string $auditUrl,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject(__('Bank details changed - :brand', ['brand' => $this->brandName]))
            ->line(__('The bank details printed on your invoices were changed.'))
            ->line(__('Changed by: :actor', ['actor' => self::escape($this->changedBy)]))
            ->line(__('When: :time', ['time' => $this->changedAt]));

        if ($this->ipAddress !== null) {
            $message->line(__('IP address: :ip', ['ip' => self::escape($this->ipAddress)]));
        }

        foreach ($this->changes as $change) {
            $message->line($change);
        }

        $message->action(__('Review the payment terms'), $this->reviewUrl);

        if ($this->auditUrl !== null) {
            $message->line(__('Audit entry: :url', ['url' => $this->auditUrl]));
        }

        return $message->line(__('If you did not expect this change, check the bank details before any invoice is sent.'));
    }

    /**
     * A value as `…` and its last 4 characters; values of 4 characters or
     * fewer show `…` only.
     */
    public static function mask(string $value): string
    {
        return mb_strlen($value) <= 4 ? self::MASK : self::MASK.mb_substr($value, -4);
    }

    /**
     * Backslash-escapes the characters Markdown would read as links, code or
     * emphasis; Blade escapes the HTML.
     */
    public static function escape(string $text): string
    {
        return (string) preg_replace('/([\\\\`*_\[\]<>])/', '\\\\$1', $text);
    }
}
