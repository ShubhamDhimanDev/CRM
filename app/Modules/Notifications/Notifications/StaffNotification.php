<?php

namespace App\Modules\Notifications\Notifications;

use App\Modules\Notifications\Queries\MailBrandingQuery;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * The one Laravel notification behind every staff notification type
 * (DES-0008 "Staff notifications"), sent by `Actions\NotifyUsers` to one
 * user with the channels resolved for that user.
 *
 * Queued on `notifications` after the sender's transaction commits. It
 * carries plain data only (the subject as alias and id), so a queued job
 * never depends on a model class or a record that changed meanwhile. The
 * mail uses the branded layout with the brand as it is when the job runs.
 */
class StaffNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Characters of the body in a push message; devices show a few lines and
     * push services limit the size.
     */
    private const int PUSH_BODY_MAX = 300;

    private const int SMS_TITLE_MAX = 100;

    /**
     * Each channel's job is tried this many times.
     */
    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [60, 300];

    /**
     * @param  string  $typeKey  The registered type key
     * @param  array{title: string, body: string|null, url: string|null, subject_type: string|null, subject_id: int|string|null, action_label: string|null}  $data  From `NotificationData::toArray()`
     * @param  list<string>  $channels  Laravel channel names or classes for this user
     */
    public function __construct(
        public string $typeKey,
        public array $data,
        public array $channels,
    ) {
        $this->onQueue(QueueName::Notifications->value);
        $this->afterCommit();
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $this->channels;
    }

    /**
     * The stored in-app notification (DES-0008 `notifications.data`).
     *
     * @return array{type_key: string, title: string, body: string|null, url: string|null, subject_type: string|null, subject_id: int|string|null}
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'type_key' => $this->typeKey,
            'title' => $this->data['title'],
            'body' => $this->data['body'],
            'url' => $this->data['url'],
            'subject_type' => $this->data['subject_type'],
            'subject_id' => $this->data['subject_id'],
        ];
    }

    /**
     * The email, in the branded layout, from the brand's sender name.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $branding = app(MailBrandingQuery::class)->current();

        return (new MailMessage)
            ->from(config()->string('mail.from.address'), $branding->fromName)
            ->subject($this->data['title'])
            ->view(['html' => 'mail.notifications.staff', 'text' => 'mail.notifications.staff-text'], [
                'branding' => $branding,
                'title' => $this->data['title'],
                'body' => $this->data['body'],
                'actionUrl' => $this->actionUrl(),
                'actionLabel' => $this->data['action_label'] ?? __('Open'),
            ]);
    }

    /**
     * What a push message carries: these fields and nothing else (DES-0008).
     * The tag makes a repeated delivery replace the first one.
     *
     * @return array{title: string, body: string, url: string|null, tag: string}
     */
    public function toPush(object $notifiable): array
    {
        return [
            'title' => $this->data['title'],
            'body' => Str::limit($this->data['body'] ?? '', self::PUSH_BODY_MAX),
            'url' => $this->data['url'],
            'tag' => $this->id,
        ];
    }

    /**
     * One line and the link: every SMS costs money, and a long one costs more.
     */
    public function toSms(object $notifiable): string
    {
        return implode(' ', array_filter([Str::limit($this->data['title'], self::SMS_TITLE_MAX), $this->actionUrl()]));
    }

    /**
     * The link as an absolute URL, so it works from a mail client.
     */
    private function actionUrl(): ?string
    {
        return $this->data['url'] === null ? null : url($this->data['url']);
    }
}
