<?php

namespace App\Modules\Leads\Models;

use App\Modules\Leads\Database\Factories\LeadSourceFactory;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where leads come from (DES-0007 "Leads", K18). Morph alias `leads.source`.
 *
 * `field_map` maps incoming field names to targets (`contact.first_name`,
 * `deal.title`, `cf.<key>`, `attribution.utm_source`, `message`); `options`
 * holds captcha, honeypot, allowed origins, success page, the fields as the
 * embedded form shows them, default tags and default channel. An inactive or archived source accepts no submissions;
 * `public_key` is the rotatable form key.
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property SourceType $type
 * @property string|null $public_key
 * @property int|null $pipeline_id
 * @property array<string, string>|null $field_map
 * @property array<string, mixed>|null $options
 * @property bool $is_active
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Pipeline|null $pipeline
 */
#[Fillable(['key', 'name', 'type', 'public_key', 'pipeline_id', 'field_map', 'options', 'is_active', 'archived_at'])]
#[UseFactory(LeadSourceFactory::class)]
class LeadSource extends Model
{
    /** @use HasFactory<LeadSourceFactory> */
    use HasFactory, RecordsAudit;

    public const string ALIAS = 'leads.source';

    /**
     * The key of the source of leads entered by hand.
     */
    public const string MANUAL = 'manual';

    /**
     * The key of the source of missed calls and SMS.
     */
    public const string PHONE = 'phone';

    /**
     * The pipeline new leads go to; null means the default pipeline.
     *
     * @return BelongsTo<Pipeline, $this>
     */
    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(Pipeline::class);
    }

    /**
     * Whether it takes submissions now: active and not archived (K18).
     */
    public function acceptsSubmissions(): bool
    {
        return $this->is_active && $this->archived_at === null;
    }

    /**
     * The manual and import sources, which are always on (K18).
     */
    public function isBuiltIn(): bool
    {
        return in_array($this->type, [SourceType::Manual, SourceType::Import], true);
    }

    /**
     * The form key is a credential for posting leads, so it stays out of
     * audit diffs.
     *
     * @return list<string>
     */
    public function auditRedact(): array
    {
        return ['public_key'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => SourceType::class,
            'pipeline_id' => 'integer',
            'field_map' => 'array',
            'options' => 'array',
            'is_active' => 'boolean',
            'archived_at' => 'immutable_datetime',
        ];
    }
}
