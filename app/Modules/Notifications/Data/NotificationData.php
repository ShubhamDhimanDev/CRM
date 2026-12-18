<?php

namespace App\Modules\Notifications\Data;

use Illuminate\Database\Eloquent\Model;

/**
 * What one staff notification says (DES-0008 "Staff notifications"): the
 * same text goes to every channel.
 *
 * The texts are plain text, never Markdown or HTML: every channel escapes
 * them. The link should be a path or URL of this install (from `route()`);
 * the page it opens checks access again. The subject is the record the
 * notification is about: `Actions\NotifyUsers` sends only to users who may
 * view it, and only its morph alias and id are stored.
 */
final readonly class NotificationData
{
    public const int TITLE_MAX = 150;

    public const int BODY_MAX = 1000;

    /**
     * @param  string  $title  One line, also the email subject
     * @param  string|null  $body  A few sentences of detail
     * @param  string|null  $url  Where the notification leads, for example the deal page
     * @param  Model|null  $subject  The record it is about; it needs a morph alias
     * @param  string|null  $actionLabel  The email button text; "Open" when null
     */
    public function __construct(
        public string $title,
        public ?string $body = null,
        public ?string $url = null,
        public ?Model $subject = null,
        public ?string $actionLabel = null,
    ) {}

    /**
     * The stored and queued form: the subject as its morph alias and id,
     * texts cut to their maximum length.
     *
     * @return array{title: string, body: string|null, url: string|null, subject_type: string|null, subject_id: int|string|null, action_label: string|null}
     */
    public function toArray(): array
    {
        $subjectId = $this->subject?->getKey();

        return [
            'title' => mb_substr($this->title, 0, self::TITLE_MAX),
            'body' => $this->body === null ? null : mb_substr($this->body, 0, self::BODY_MAX),
            'url' => $this->url,
            'subject_type' => $this->subject?->getMorphClass(),
            'subject_id' => is_int($subjectId) || is_string($subjectId) ? $subjectId : null,
            'action_label' => $this->actionLabel,
        ];
    }
}
