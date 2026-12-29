<?php

namespace App\Modules\Scheduling\Models;

use App\Models\User;
use App\Modules\Contacts\Models\CompanyAsset;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use App\Modules\Scheduling\Database\Factories\ServiceReminderFactory;
use App\Modules\Scheduling\Enums\ServiceReminderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * When something of a customer, such as a vehicle, is due for its next
 * service (DES-0028). Morph alias `scheduling.service_reminder`.
 *
 * It has no access of its own: who sees the contact sees it, and who may
 * change the contact may change it. Days are `Y-m-d` in the install timezone.
 *
 * @property int $id
 * @property int $contact_id
 * @property int|null $company_asset_id
 * @property int|null $booking_id The job it counts from; null when somebody entered it
 * @property string|null $vehicle_key Null for an asset, and when it is not known what the job was done on
 * @property string|null $label
 * @property string|null $serviced_on
 * @property string $due_on
 * @property ServiceReminderStatus $status
 * @property CarbonImmutable|null $reminded_at When the customer got the email
 * @property CarbonImmutable|null $call_planned_at When a colleague got the task to call
 * @property CarbonImmutable|null $closed_at
 * @property int|null $closed_by
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Contact $contact
 * @property-read CompanyAsset|null $asset
 * @property-read Booking|null $booking
 */
#[Fillable(['contact_id', 'company_asset_id', 'booking_id', 'vehicle_key', 'label', 'serviced_on', 'due_on', 'status', 'reminded_at', 'call_planned_at', 'closed_at', 'closed_by', 'created_by'])]
#[UseFactory(ServiceReminderFactory::class)]
class ServiceReminder extends Model
{
    /** @use HasFactory<ServiceReminderFactory> */
    use HasFactory, RecordsAudit;

    public const string ALIAS = 'scheduling.service_reminder';

    public const string UPDATE_PERMISSION = 'contacts.contact.update';

    /**
     * Those still to come, without assets that were taken out of use.
     *
     * @param  Builder<static>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', ServiceReminderStatus::Open)
            ->where(fn (Builder $query): Builder => $query
                ->whereNull('company_asset_id')
                ->orWhereIn('company_asset_id', CompanyAsset::query()->whereNull('archived_at')->select('id')));
    }

    /**
     * Those of the contacts the user reaches for the scoped ability.
     *
     * @param  Builder<static>  $query
     */
    public function scopeOfContactsVisibleTo(Builder $query, User $user, string $permission): void
    {
        $query->whereIn('contact_id', Contact::query()->visibleTo($user, $permission)->select('id'));
    }

    /**
     * What is due, as the customer knows it; null when that is not known.
     */
    public function vehicleName(): ?string
    {
        return $this->asset === null
            ? $this->label
            : implode(', ', array_filter([$this->asset->identifier, $this->asset->name]));
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    /**
     * @return BelongsTo<CompanyAsset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(CompanyAsset::class, 'company_asset_id');
    }

    /**
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function auditLabel(): ?string
    {
        return $this->vehicleName();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'contact_id' => 'integer',
            'company_asset_id' => 'integer',
            'booking_id' => 'integer',
            'status' => ServiceReminderStatus::class,
            'reminded_at' => 'immutable_datetime',
            'call_planned_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'closed_by' => 'integer',
            'created_by' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
