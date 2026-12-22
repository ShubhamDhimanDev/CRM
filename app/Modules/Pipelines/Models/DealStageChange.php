<?php

namespace App\Modules\Pipelines\Models;

use App\Models\User;
use App\Modules\Pipelines\Database\Factories\DealStageChangeFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stage a deal entered (DES-0007 K14). Written by Pipelines' Actions
 * next to the timeline entry and the audit entry; never changed afterwards.
 * `from_stage_id` is null for the row written when the deal was created;
 * `changed_by` is null when the system moved the deal.
 *
 * @property int $id
 * @property int $deal_id
 * @property int|null $from_stage_id
 * @property int $to_stage_id
 * @property int|null $changed_by
 * @property CarbonImmutable $changed_at
 * @property-read Deal $deal
 * @property-read PipelineStage|null $fromStage
 * @property-read PipelineStage $toStage
 * @property-read User|null $changedBy
 */
#[Fillable(['deal_id', 'from_stage_id', 'to_stage_id', 'changed_by', 'changed_at'])]
#[UseFactory(DealStageChangeFactory::class)]
class DealStageChange extends Model
{
    /** @use HasFactory<DealStageChangeFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return BelongsTo<Deal, $this>
     */
    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class)->withTrashed();
    }

    /**
     * @return BelongsTo<PipelineStage, $this>
     */
    public function fromStage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class, 'from_stage_id');
    }

    /**
     * @return BelongsTo<PipelineStage, $this>
     */
    public function toStage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class, 'to_stage_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'deal_id' => 'integer',
            'from_stage_id' => 'integer',
            'to_stage_id' => 'integer',
            'changed_by' => 'integer',
            'changed_at' => 'immutable_datetime',
        ];
    }
}
