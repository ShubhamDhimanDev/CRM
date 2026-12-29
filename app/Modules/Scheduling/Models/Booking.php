<?php

namespace App\Modules\Scheduling\Models;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\Concerns\AppliesVisibility;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use App\Modules\Platform\Contracts\HasVisibility;
use App\Modules\Platform\Models\Team;
use App\Modules\Scheduling\Database\Factories\BookingFactory;
use App\Modules\Scheduling\Enums\BookingStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/**
 * A job booked for a deal (DES-0010). Morph alias `scheduling.booking`.
 *
 * A scoped record: the deal's owner and the technician both reach it through
 * `own` scope, and the deal's team through `team` scope. It lies on one local
 * day, `local_date` (`Y-m-d`). Cancelled, never deleted (B6).
 *
 * @property int $id
 * @property int $deal_id
 * @property int $contact_id
 * @property int $technician_id
 * @property int|null $vehicle_id Null for the usual one of the technician
 * @property int|null $owner_id
 * @property int|null $team_id
 * @property BookingStatus $status
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property string $local_date
 * @property string|null $address_line1
 * @property string|null $address_line2
 * @property string|null $locality
 * @property string|null $postcode
 * @property string|null $notes
 * @property CarbonImmutable|null $on_the_way_at When the technician left for it
 * @property CarbonImmutable|null $arrives_at When they expect to be there; null when they did not say
 * @property string|null $completion_note
 * @property string|null $signature_path
 * @property string|null $signed_by_name
 * @property string|null $signature_statement
 * @property CarbonImmutable|null $signed_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $completed_by
 * @property int|null $cancelled_by
 * @property string|null $cancel_reason
 * @property int $reschedule_count
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Deal $deal
 * @property-read Contact $contact
 * @property-read User $technician
 * @property-read Vehicle|null $vehicle
 * @property-read User|null $owner
 * @property-read Team|null $team
 * @property-read User|null $completer
 * @property-read User|null $canceller
 * @property-read User|null $creator
 */
#[Fillable(['deal_id', 'contact_id', 'technician_id', 'vehicle_id', 'owner_id', 'team_id', 'status', 'starts_at', 'ends_at', 'local_date', 'address_line1', 'address_line2', 'locality', 'postcode', 'notes', 'on_the_way_at', 'arrives_at', 'completion_note', 'signature_path', 'signed_by_name', 'signature_statement', 'signed_at', 'completed_at', 'cancelled_at', 'completed_by', 'cancelled_by', 'cancel_reason', 'reschedule_count', 'created_by'])]
#[UseFactory(BookingFactory::class)]
class Booking extends Model implements HasVisibility
{
    /** @use HasFactory<BookingFactory> */
    use AppliesVisibility, HasFactory, RecordsAudit;

    public const string ALIAS = 'scheduling.booking';

    /**
     * The scoped view ability.
     */
    public const string VIEW_PERMISSION = 'scheduling.booking.view';

    public const string CREATE_PERMISSION = 'scheduling.booking.create';

    public const string UPDATE_PERMISSION = 'scheduling.booking.update';

    public const string COMPLETE_PERMISSION = 'scheduling.booking.complete';

    public const int PHOTOS_MAX = 30;

    /**
     * Why the system cancelled it.
     */
    public const string DEAL_LOST = 'deal_lost';

    public const string DEAL_DELETED = 'deal_deleted';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'reschedule_count' => 0,
    ];

    /**
     * The deal's owner and the technician both reach the booking through `own` scope.
     *
     * @return list<string>
     */
    public function visibilityOwnerColumns(): array
    {
        return ['owner_id', 'technician_id'];
    }

    /**
     * @return BelongsTo<Deal, $this>
     */
    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class)->withTrashed();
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
    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /**
     * @return HasMany<BookingPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(BookingPhoto::class);
    }

    /**
     * Directions to the job in the maps app of a phone; it needs no key. Null
     * when no address is known.
     */
    public function directionsUrl(): ?string
    {
        $address = $this->address();

        return $address === null ? null : 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($address);
    }

    /**
     * Where the job is, on one line; null when no address is known.
     */
    public function address(): ?string
    {
        $locality = trim("{$this->locality} {$this->postcode}");
        $parts = array_filter([$this->address_line1, $this->address_line2, $locality], fn (?string $part): bool => $part !== null && $part !== '');

        return $parts === [] ? null : implode(', ', $parts);
    }

    /**
     * Refuses a change of a completed or cancelled booking, which are final.
     *
     * @throws ValidationException keyed `booking`
     */
    public function assertScheduled(): void
    {
        $refusal = match ($this->status) {
            BookingStatus::Scheduled => null,
            BookingStatus::Completed => 'This job was completed already.',
            BookingStatus::Cancelled => 'This job was cancelled.',
        };

        if ($refusal !== null) {
            throw ValidationException::withMessages(['booking' => __($refusal)]);
        }
    }

    /**
     * Why it was cancelled, in words.
     */
    public function cancelReasonText(): ?string
    {
        return match ($this->cancel_reason) {
            self::DEAL_LOST => (string) __('The deal was lost.'),
            self::DEAL_DELETED => (string) __('The deal was deleted.'),
            default => $this->cancel_reason,
        };
    }

    public function auditLabel(): ?string
    {
        return $this->deal->title;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'deal_id' => 'integer',
            'contact_id' => 'integer',
            'technician_id' => 'integer',
            'vehicle_id' => 'integer',
            'owner_id' => 'integer',
            'team_id' => 'integer',
            'status' => BookingStatus::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'on_the_way_at' => 'immutable_datetime',
            'arrives_at' => 'immutable_datetime',
            'signed_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'completed_by' => 'integer',
            'cancelled_by' => 'integer',
            'reschedule_count' => 'integer',
            'created_by' => 'integer',
        ];
    }
}
