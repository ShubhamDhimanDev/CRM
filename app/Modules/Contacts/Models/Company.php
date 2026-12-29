<?php

namespace App\Modules\Contacts\Models;

use App\Models\User;
use App\Modules\Contacts\Database\Factories\CompanyFactory;
use App\Modules\Platform\Contracts\Concerns\AppliesVisibility;
use App\Modules\Platform\Contracts\Concerns\HasCustomFields;
use App\Modules\Platform\Contracts\Concerns\HasTags;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use App\Modules\Platform\Contracts\HasVisibility;
use App\Modules\Platform\Contracts\RecordVisibility;
use App\Modules\Platform\Data\Casts\AsMoney;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Enums\VisibilityScope;
use App\Modules\Platform\Models\Team;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A business customer with its people, what it owns (its assets, such as
 * vehicles) and its payment terms (DES-0026). Morph alias `contacts.company`;
 * custom fields and tags.
 *
 * A scoped record: reached through its owner and team (`visibleTo`), and, for
 * viewing only, through any of its contacts the user can see.
 *
 * @property int $id
 * @property string $name
 * @property string|null $business_number
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $address_line1
 * @property string|null $address_line2
 * @property string|null $locality
 * @property string|null $region
 * @property string|null $postcode
 * @property string|null $country_code
 * @property int|null $payment_due_days Null for the payment terms of the settings
 * @property Money|null $credit_limit Null for no limit
 * @property bool $is_on_hold
 * @property string|null $hold_reason
 * @property int|null $owner_id
 * @property int|null $team_id
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read User|null $owner
 * @property-read Team|null $team
 * @property-read Collection<int, Contact> $contacts
 * @property-read Collection<int, CompanyAsset> $assets
 */
#[Fillable(['name', 'business_number', 'email', 'phone', 'address_line1', 'address_line2', 'locality', 'region', 'postcode', 'country_code', 'payment_due_days', 'credit_limit', 'is_on_hold', 'hold_reason', 'owner_id', 'team_id', 'created_by'])]
#[UseFactory(CompanyFactory::class)]
class Company extends Model implements HasVisibility
{
    use AppliesVisibility {
        scopeVisibleTo as private applyOwnershipVisibility;
    }
    use HasCustomFields;

    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    use HasTags, RecordsAudit, SoftDeletes;

    public const string ALIAS = 'contacts.company';

    /**
     * The scoped view ability; the only one the company's contacts widen.
     */
    public const string VIEW_PERMISSION = 'contacts.company.view';

    public const string CREATE_PERMISSION = 'contacts.company.create';

    public const string UPDATE_PERMISSION = 'contacts.company.update';

    public const string DELETE_PERMISSION = 'contacts.company.delete';

    /**
     * To set payment terms, credit limit and hold.
     */
    public const string TERMS_PERMISSION = 'contacts.company.terms';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['is_on_hold' => false];

    /**
     * The company the contact works for, also when the contact was deleted.
     */
    public static function ofContact(int $contactId): ?self
    {
        return self::query()
            ->whereIn('id', Contact::withTrashed()->whereKey($contactId)->select('company_id'))
            ->first();
    }

    /**
     * Only the companies the user reaches for the scoped ability; for viewing
     * also those of a contact they can see.
     *
     * @param  Builder<static>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user, string $permission): void
    {
        $scope = app(RecordVisibility::class)->scopeFor($user, $permission);

        // Seeing its people is not enough without the ability itself.
        if ($permission !== self::VIEW_PERMISSION || $scope === null || $scope === VisibilityScope::All) {
            $this->applyOwnershipVisibility($query, $user, $permission);

            return;
        }

        $query->where(function (Builder $visible) use ($user, $permission): void {
            $visible->where(fn (Builder $owned) => $this->applyOwnershipVisibility($owned, $user, $permission))
                ->orWhereIn($visible->qualifyColumn('id'), Contact::query()
                    ->visibleTo($user, Contact::VIEW_PERMISSION)
                    ->whereNotNull('company_id')
                    ->select('company_id'));
        });
    }

    public function isViewableBy(User $user): bool
    {
        return self::query()->whereKey($this->id)->visibleTo($user, self::VIEW_PERMISSION)->exists();
    }

    /**
     * @return HasMany<Contact, $this>
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    /**
     * @return HasMany<CompanyAsset, $this>
     */
    public function assets(): HasMany
    {
        return $this->hasMany(CompanyAsset::class);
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

    public function auditLabel(): ?string
    {
        return $this->name;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payment_due_days' => 'integer',
            'credit_limit' => AsMoney::rounded(),
            'is_on_hold' => 'boolean',
            'owner_id' => 'integer',
            'team_id' => 'integer',
            'created_by' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }
}
