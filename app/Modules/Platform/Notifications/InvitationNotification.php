<?php

namespace App\Modules\Platform\Notifications;

use App\Modules\Platform\Enums\QueueName;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Emails the invitation link (DES-0003 "Users and invitations"): sent on
 * demand to the invited address by `InviteUser` and `ResendInvitation`
 * once the outermost transaction commits.
 *
 * Queued on `notifications`. The job carries the plain token, the only copy
 * outside the mail, so its payload is encrypted. Text typed by people (the
 * brand and inviter names) is escaped, so it cannot add Markdown links.
 */
class InvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [60, 300];

    /**
     * @param  string  $token  The plain token; only its hash is stored
     */
    public function __construct(
        public string $token,
        public string $brandName,
        public string $inviterName,
        public CarbonImmutable $expiresAt,
    ) {
        $this->onQueue(QueueName::Notifications->value);
    }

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
        return (new MailMessage)
            ->subject(__('You are invited to :brand', ['brand' => $this->brandName]))
            ->line(__(':inviter invited you to join :brand.', [
                'inviter' => BankDetailsChanged::escape($this->inviterName),
                'brand' => BankDetailsChanged::escape($this->brandName),
            ]))
            ->action(__('Accept the invitation'), $this->acceptUrl())
            ->line(__('This link can be used once and expires on :date (UTC).', ['date' => $this->expiresAt->utc()->format('Y-m-d H:i')]))
            ->line(__('If you did not expect this invitation, you can ignore this email.'));
    }

    /**
     * The acceptance page for the token.
     */
    public function acceptUrl(): string
    {
        return route('platform.invitations.show', ['token' => $this->token]);
    }
}
