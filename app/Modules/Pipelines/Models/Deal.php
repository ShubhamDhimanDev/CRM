<?php

namespace App\Modules\Pipelines\Models;

use App\Models\User;
use App\Modules\Contacts\Models\CompanyAsset;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Database\Factories\DealFactory;
use App\Modules\Pipelines\Enums\DealPriority;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Platform\Contracts\Concerns\AppliesVisibility;
use App\Modules\Platform\Contracts\Concerns\HasCustomFields;
use App\Modules\Platform\Contracts\Concerns\HasTags;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use App\Modules\Platform\Contracts\HasVisibility;
use App\Modules\Platform\Data\Casts\AsMoney;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Models\Team;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A deal, which is also how a captured lead is stored (DES-0007 K1). Morph
 * alias `pipelines.deal`; custom fields, tags, and fields on documents.
 *
 * A scoped record (owner and team); with no owner it waits in its team's
 * queue. `status` always equals the stage's type (K4); both change only
 * through Pipelines' Actions, which also write the stage history. `value`
 * is an amount of the install currency (DES-0009 M10), rounded to its minor
 * units on write: the expected value while open, the final value once won.
 *
 * @property int $id
 * @property string $title
 * @property int $contact_id
 * @property int $pipeline_id
 * @property int $stage_id
 * @property DealStatus $status
 * @property Money|null $value
 * @property DealPriority $priority
 * @property int|null $owner_id
 * @property int|null $team_id
 * @property CarbonImmutable $stage_entered_at
 * @property CarbonImmutable|null $first_contacted_at
 * @property CarbonImmutable|null $last_activity_at
 * @property CarbonImmutable|null $won_at
 * @property CarbonImmutable|null $lost_at
 * @property CarbonImmutable|null $closed_at
 * @property int|null $lost_reason_id
 * @property string|null $lost_note
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read Contact $contact
 * @property-read Pipeline $pipeline
 * @property-read PipelineStage $stage
 * @property-read User|null $owner
 * @property-read Team|null $team
 * @property-read LostReason|null $lostReason
 * @property-read User|null $creator
 * @property-read Collection<int, DealStageChange> $stageChanges
 * @property-read Collection<int, CompanyAsset> $assets
 */
#[Fillable(['title', 'contact_id', 'pipeline_id', 'stage_id', 'status', 'value', 'priority', 'owner_id', 'team_id', 'stage_entered_at', 'first_contacted_at', 'last_activity_at', 'won_at', 'lost_at', 'closed_at', 'lost_reason_id', 'lost_note', 'created_by'])]
#[UseFactory(DealFactory::class)]
class Deal extends Model implements HasVisibility
{
    /** @use HasFactory<DealFactory> */
    use AppliesVisibility, HasCustomFields, HasFactory, HasTags, RecordsAudit, SoftDeletes;

    public const string ALIAS = 'pipelines.deal';

    /**
     * The scoped view ability.
     */
    public const string VIEW_PERMISSION = 'pipelines.deal.view';

    /**
     * The contact, also after it was soft-deleted (merged away).
     *
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Pipeline, $this>
     */
    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(Pipeline::class);
    }

    /**
     * @return BelongsTo<PipelineStage, $this>
     */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class, 'stage_id');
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
     * @return BelongsTo<LostReason, $this>
     */
    public function lostReason(): BelongsTo
    {
        return $this->belongsTo(LostReason::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * What of the customer's company it is about, such as vehicles (DES-0026).
     *
     * @return BelongsToMany<CompanyAsset, $this>
     */
    public function assets(): BelongsToMany
    {
        return $this->belongsToMany(CompanyAsset::class, 'deal_assets')->orderBy('identifier')->orderBy('company_assets.id');
    }

    /**
     * The stage history, oldest first.
     *
     * @return HasMany<DealStageChange, $this>
     */
    public function stageChanges(): HasMany
    {
        return $this->hasMany(DealStageChange::class)->orderBy('id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'contact_id' => 'integer',
            'pipeline_id' => 'integer',
            'stage_id' => 'integer',
            'status' => DealStatus::class,
            'value' => AsMoney::rounded(),
            'priority' => DealPriority::class,
            'owner_id' => 'integer',
            'team_id' => 'integer',
            'stage_entered_at' => 'immutable_datetime',
            'first_contacted_at' => 'immutable_datetime',
            'last_activity_at' => 'immutable_datetime',
            'won_at' => 'immutable_datetime',
            'lost_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'lost_reason_id' => 'integer',
            'created_by' => 'integer',
        ];
    }
}
