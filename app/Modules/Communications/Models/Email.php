<?php

namespace App\Modules\Communications\Models;

use App\Models\User;
use App\Modules\Communications\Database\Factories\EmailFactory;
use App\Modules\Communications\Enums\EmailDirection;
use App\Modules\Communications\Enums\EmailStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An email of a conversation (DES-0012). Morph alias `communications.email`.
 *
 * `html` is untrusted and only ever shown by `EmailContentController`. A file
 * of `attachments` has a `path` while the CRM still keeps it itself, that is
 * until its email was sent and read back from the mailbox. `reply_headers` is
 * null until then too. `attempted_at` is set while it is unknown whether the
 * provider took the email. `message_id_hash` finds the copy of the same email
 * in the mailbox of a colleague.
 *
 * @property int $id
 * @property int $email_thread_id
 * @property int $mailbox_id
 * @property string|null $provider_message_id
 * @property string|null $message_id_hash
 * @property EmailDirection $direction
 * @property array{address: string, name: string|null}|null $from
 * @property list<array{address: string, name: string|null}>|null $to
 * @property list<array{address: string, name: string|null}>|null $cc
 * @property list<array{address: string, name: string|null}>|null $bcc
 * @property array{message_id: string|null, references: string|null, reply_to: list<array{address: string, name: string|null}>}|null $reply_headers
 * @property string|null $text
 * @property string|null $html
 * @property bool $is_cut
 * @property list<array{id: string, name: string, type: string, size: int, content_id: string|null, path?: string}>|null $attachments
 * @property bool $is_automatic
 * @property EmailStatus|null $status
 * @property string|null $error
 * @property string|null $idempotency_key
 * @property int|null $sent_by
 * @property CarbonImmutable|null $attempted_at
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read EmailThread $thread
 * @property-read Mailbox $mailbox
 * @property-read User|null $sender
 */
#[Fillable(['email_thread_id', 'mailbox_id', 'provider_message_id', 'message_id_hash', 'direction', 'from', 'to', 'cc', 'bcc', 'reply_headers', 'text', 'html', 'is_cut', 'attachments', 'is_automatic', 'status', 'error', 'idempotency_key', 'sent_by', 'attempted_at', 'occurred_at'])]
#[UseFactory(EmailFactory::class)]
class Email extends Model
{
    /** @use HasFactory<EmailFactory> */
    use HasFactory;

    public const string ALIAS = 'communications.email';

    /**
     * Bytes kept of each text; a longer one is cut.
     */
    public const int TEXT_MAX = 1_000_000;

    /**
     * The width of `error`.
     */
    public const int ERROR_MAX = 1000;

    /**
     * @return BelongsTo<EmailThread, $this>
     */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(EmailThread::class, 'email_thread_id');
    }

    /**
     * @return BelongsTo<Mailbox, $this>
     */
    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public static function hashOf(?string $messageId): ?string
    {
        return $messageId === null || $messageId === '' ? null : hash('sha256', $messageId);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_thread_id' => 'integer',
            'mailbox_id' => 'integer',
            'direction' => EmailDirection::class,
            'from' => 'encrypted:array',
            'to' => 'encrypted:array',
            'cc' => 'encrypted:array',
            'bcc' => 'encrypted:array',
            'reply_headers' => 'encrypted:array',
            'text' => 'encrypted',
            'html' => 'encrypted',
            'is_cut' => 'boolean',
            'attachments' => 'array',
            'is_automatic' => 'boolean',
            'status' => EmailStatus::class,
            'sent_by' => 'integer',
            'attempted_at' => 'immutable_datetime',
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
