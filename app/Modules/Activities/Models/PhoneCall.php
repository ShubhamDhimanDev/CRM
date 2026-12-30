<?php

namespace App\Modules\Activities\Models;

use App\Models\User;
use App\Modules\Activities\Database\Factories\PhoneCallFactory;
use App\Modules\Activities\Enums\CallDirection;
use App\Modules\Activities\Enums\CallOutcome;
use App\Modules\Contacts\Models\Contact;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A call that runs through the phone provider (DES-0034). Morph alias
 * `activities.phone_call`.
 *
 * `phone` is the customer's number. An ended call without an `outcome` never
 * reached the customer, because the user did not pick up their own phone.
 * `context` is the record the call was started from. Rows are deleted after
 * 90 days (`model:prune`): the timeline keeps what matters.
 *
 * @property int $id
 * @property string $provider
 * @property string|null $external_id
 * @property CallDirection $direction
 * @property string $phone
 * @property int|null $contact_id
 * @property string|null $context_type
 * @property int|null $context_id
 * @property int|null $user_id
 * @property CallOutcome|null $outcome
 * @property int|null $seconds
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $ended_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Contact|null $contact
 * @property-read Model|null $context
 * @property-read User|null $user
 */
#[Fillable(['provider', 'external_id', 'direction', 'phone', 'contact_id', 'context_type', 'context_id', 'user_id', 'outcome', 'seconds', 'started_at', 'ended_at'])]
#[UseFactory(PhoneCallFactory::class)]
class PhoneCall extends Model
{
    /** @use HasFactory<PhoneCallFactory> */
    use HasFactory, MassPrunable;

    public const string ALIAS = 'activities.phone_call';

    public const int RETENTION_DAYS = 90;

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function context(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(self::RETENTION_DAYS));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'direction' => CallDirection::class,
            'contact_id' => 'integer',
            'context_id' => 'integer',
            'user_id' => 'integer',
            'outcome' => CallOutcome::class,
            'seconds' => 'integer',
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
        ];
    }
}
