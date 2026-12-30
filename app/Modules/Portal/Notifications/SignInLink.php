<?php

namespace App\Modules\Portal\Notifications;

use App\Modules\Notifications\Queries\MailBrandingQuery;
use App\Modules\Portal\Jobs\SendSignInLink;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/**
 * The email with the sign-in link. Sent from a job and never queued or kept
 * itself, because it holds the only copy of the token: staff must not find
 * the link among the messages of a contact.
 */
class SignInLink extends Notification
{
    public function __construct(#[SensitiveParameter] public readonly string $token) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $branding = app(MailBrandingQuery::class)->current();
        $title = __('Your sign-in link for :brand', ['brand' => $branding->name]);

        return (new MailMessage)
            ->from(config()->string('mail.from.address'), $branding->fromName)
            ->subject($title)
            ->view(['html' => 'mail.notifications.staff', 'text' => 'mail.notifications.staff-text'], [
                'branding' => $branding,
                'title' => $title,
                'body' => __("Open the link to see your quotes, invoices and bookings. It works once, for :minutes minutes.\n\nIf you did not ask for it, you can ignore this email.", ['minutes' => SendSignInLink::MINUTES]),
                'actionUrl' => route('portal.enter', ['token' => $this->token]),
                'actionLabel' => __('Sign in'),
            ]);
    }
}
