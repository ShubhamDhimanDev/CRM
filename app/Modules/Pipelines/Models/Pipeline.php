<?php

namespace App\Modules\Pipelines\Models;

use App\Modules\Pipelines\Database\Factories\PipelineFactory;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A sales pipeline (DES-0007 "Pipelines", K13). Morph alias
 * `pipelines.pipeline`. `key` never changes; exactly one pipeline is the
 * default (kept by Pipelines' Actions); archived, never deleted.
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property int $position
 * @property bool $is_default
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, PipelineStage> $stages
 * @property-read Collection<int, Deal> $deals
 */
#[Fillable(['key', 'name', 'position', 'is_default', 'archived_at'])]
#[UseFactory(PipelineFactory::class)]
class Pipeline extends Model
{
    /** @use HasFactory<PipelineFactory> */
    use HasFactory, RecordsAudit;

    public const string ALIAS = 'pipelines.pipeline';

    /**
     * The stages in board order; won and lost sort last by their position.
     *
     * @return HasMany<PipelineStage, $this>
     */
    public function stages(): HasMany
    {
        return $this->hasMany(PipelineStage::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasMany<Deal, $this>
     */
    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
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
            'position' => 'integer',
            'is_default' => 'boolean',
            'archived_at' => 'immutable_datetime',
        ];
    }
}
