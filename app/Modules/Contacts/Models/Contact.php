<?php

namespace App\Modules\Contacts\Models;

use App\Models\User;
use App\Modules\Contacts\Database\Factories\ContactFactory;
use App\Modules\Platform\Contracts\Concerns\AppliesVisibility;
use App\Modules\Platform\Contracts\Concerns\HasCustomFields;
use App\Modules\Platform\Contracts\Concerns\HasTags;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use App\Modules\Platform\Contracts\HasVisibility;
use App\Modules\Platform\Models\Team;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A person the business deals with (DES-0007 "Contacts", K5, K6). Morph
 * alias `contacts.contact`; custom fields and tags.
 *
 * A scoped record: reached through its owner and team (`visibleTo`), and,
 * once Pipelines contributes it, through a deal the user can see (K5).
 * `display_name`, `email_normalized` and `phone_e164` are set by Contacts'
 * Actions, never by forms. A merged-away contact keeps `merged_into_id` and
 * is soft-deleted.
 *
 * @property int $id
 * @property string $first_name
 * @property string|null $last_name
 * @property string $display_name
 * @property string|null $email
 * @property string|null $email_normalized
 * @property string|null $phone
 * @property string|null $phone_e164
 * @property string|null $address_line1
 * @property string|null $address_line2
 * @property string|null $locality
 * @property string|null $region
 * @property string|null $postcode
 * @property string|null $country_code
 * @property int|null $owner_id
 * @property int|null $team_id
 * @property int|null $merged_into_id
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read User|null $owner
 * @property-read Team|null $team
 * @property-read Contact|null $mergedInto
 * @property-read User|null $creator
 */
#[Fillable(['first_name', 'last_name', 'display_name', 'email', 'email_normalized', 'phone', 'phone_e164', 'address_line1', 'address_line2', 'locality', 'region', 'postcode', 'country_code', 'owner_id', 'team_id', 'merged_into_id', 'created_by'])]
#[UseFactory(ContactFactory::class)]
class Contact extends Model implements HasVisibility
{
    /** @use HasFactory<ContactFactory> */
    use AppliesVisibility, HasCustomFields, HasFactory, HasTags, RecordsAudit, SoftDeletes;

    public const string ALIAS = 'contacts.contact';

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
     * The surviving contact this one was merged into.
     *
     * @return BelongsTo<Contact, $this>
     */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function auditLabel(): ?string
    {
        return $this->display_name;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'owner_id' => 'integer',
            'team_id' => 'integer',
            'merged_into_id' => 'integer',
            'created_by' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }
}
