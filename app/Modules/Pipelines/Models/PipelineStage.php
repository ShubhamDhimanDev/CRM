<?php

namespace App\Modules\Pipelines\Models;

use App\Modules\Pipelines\Database\Factories\PipelineStageFactory;
use App\Modules\Pipelines\Enums\StageType;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A stage of a pipeline (DES-0007 "Pipelines", #22, K13). Morph alias
 * `pipelines.stage`. `key` never changes within its pipeline; a stage that
 * holds deals cannot be archived (kept by Pipelines' Actions).
 *
 * `required_fields` lists the field keys a deal must have to enter the
 * stage: `value` or `cf.<custom field key>`.
 *
 * @property int $id
 * @property int $pipeline_id
 * @property string $key
 * @property string $name
 * @property StageType $type
 * @property string|null $purpose
 * @property int $position
 * @property list<string>|null $required_fields
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Pipeline $pipeline
 * @property-read Collection<int, Deal> $deals
 */
#[Fillable(['pipeline_id', 'key', 'name', 'type', 'purpose', 'position', 'required_fields', 'archived_at'])]
#[UseFactory(PipelineStageFactory::class)]
class PipelineStage extends Model
{
    /** @use HasFactory<PipelineStageFactory> */
    use HasFactory, RecordsAudit;

    public const string ALIAS = 'pipelines.stage';

    /**
     * @return BelongsTo<Pipeline, $this>
     */
    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(Pipeline::class);
    }

    /**
     * @return HasMany<Deal, $this>
     */
    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class, 'stage_id');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pipeline_id' => 'integer',
            'type' => StageType::class,
            'position' => 'integer',
            'required_fields' => 'array',
            'archived_at' => 'immutable_datetime',
        ];
    }
}
