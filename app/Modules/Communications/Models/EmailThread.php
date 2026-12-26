<?php

namespace App\Modules\Communications\Models;

use App\Modules\Communications\Database\Factories\EmailThreadFactory;
use App\Modules\Contacts\Models\Contact;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A conversation in a mailbox (DES-0012). Morph alias
 * `communications.email_thread`. `context` is the record it is about, usually
 * a deal; without one it is shown on its contacts only.
 *
 * Who may read it: `Access\ThreadAccess`, never a policy, because the Owner
 * passes every policy and a private conversation is private from them too.
 *
 * @property int $id
 * @property int $mailbox_id
 * @property string|null $provider_thread_id
 * @property string|null $context_type
 * @property int|null $context_id
 * @property string|null $subject
 * @property bool $is_private
 * @property CarbonImmutable $last_email_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Mailbox $mailbox
 * @property-read Model|null $context
 * @property-read Collection<int, Contact> $contacts
 * @property-read Collection<int, Email> $emails
 */
#[Fillable(['mailbox_id', 'provider_thread_id', 'context_type', 'context_id', 'subject', 'is_private', 'last_email_at'])]
#[UseFactory(EmailThreadFactory::class)]
class EmailThread extends Model
{
    /** @use HasFactory<EmailThreadFactory> */
    use HasFactory;

    public const string ALIAS = 'communications.email_thread';

    public const int SUBJECT_MAX = 255;

    /**
     * @return BelongsTo<Mailbox, $this>
     */
    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function context(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsToMany<Contact, $this>
     */
    public function contacts(): BelongsToMany
    {
        return $this->belongsToMany(Contact::class, 'email_thread_contact');
    }

    /**
     * @return HasMany<Email, $this>
     */
    public function emails(): HasMany
    {
        return $this->hasMany(Email::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mailbox_id' => 'integer',
            'context_id' => 'integer',
            'is_private' => 'boolean',
            'last_email_at' => 'immutable_datetime',
        ];
    }
}
