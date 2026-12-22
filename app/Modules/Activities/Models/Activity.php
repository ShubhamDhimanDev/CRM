<?php

namespace App\Modules\Activities\Models;

use App\Models\User;
use App\Modules\Activities\Database\Factories\ActivityFactory;
use App\Modules\Contacts\Models\Contact;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A timeline entry (DES-0007 "Activities", K7, K17). Morph alias
 * `activities.activity`.
 *
 * `subject` is where it happened (a deal, a quote, a message), `context`
 * the worked record whose timeline shows it (usually the deal), and
 * `contact` puts it on the contact's timeline. `type` is a key from the
 * timeline entry type registry; `summary` is rendered when written.
 * Entries are append-only except manual ones: notes can be edited by their
 * author, and notes and call logs are soft-deleted (K17). Times keep
 * milliseconds so entries of one request sort in order.
 *
 * @property int $id
 * @property string $type
 * @property string $subject_type
 * @property int $subject_id
 * @property string|null $context_type
 * @property int|null $context_id
 * @property int|null $contact_id
 * @property int|null $actor_id
 * @property CarbonImmutable $occurred_at
 * @property string $summary
 * @property string|null $body
 * @property array<string, mixed>|null $properties
 * @property bool $counts_as_contact
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read Model $subject
 * @property-read Model|null $context
 * @property-read Contact|null $contact
 * @property-read User|null $actor
 */
#[DateFormat('Y-m-d H:i:s.v')]
#[Fillable(['type', 'subject_type', 'subject_id', 'context_type', 'context_id', 'contact_id', 'actor_id', 'occurred_at', 'summary', 'body', 'properties', 'counts_as_contact'])]
#[UseFactory(ActivityFactory::class)]
class Activity extends Model
{
    /** @use HasFactory<ActivityFactory> */
    use HasFactory, SoftDeletes;

    public const string ALIAS = 'activities.activity';

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function context(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subject_id' => 'integer',
            'context_id' => 'integer',
            'contact_id' => 'integer',
            'actor_id' => 'integer',
            'occurred_at' => 'immutable_datetime',
            'properties' => 'array',
            'counts_as_contact' => 'boolean',
        ];
    }
}
