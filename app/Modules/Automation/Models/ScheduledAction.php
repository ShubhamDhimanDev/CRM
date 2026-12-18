<?php

namespace App\Modules\Automation\Models;

use App\Modules\Automation\Database\Factories\ScheduledActionFactory;
use App\Modules\Automation\Enums\ScheduledActionStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One rule step planned for a subject (DES-0008 N1, N4): engine
 * bookkeeping, written only by Automation's jobs. Morph alias
 * `automation.scheduled_action`.
 *
 * `context` holds the trigger data and a snapshot of the rule's conditions
 * and the step's parameters taken when the step was planned, so editing a
 * rule affects only steps planned afterwards.
 *
 * @property int $id
 * @property int $rule_id
 * @property string $step
 * @property string $action
 * @property string $subject_type
 * @property int $subject_id
 * @property CarbonImmutable $due_at
 * @property ScheduledActionStatus $status
 * @property string $idempotency_key
 * @property array{trigger?: string, occurrence?: string, occurred_at?: string, conditions?: list<array{condition: string, params: array<string, mixed>}>, params?: array<string, mixed>}|null $context
 * @property int $attempts
 * @property CarbonImmutable|null $claimed_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read AutomationRule $rule
 * @property-read Model|null $subject
 */
#[Fillable(['rule_id', 'step', 'action', 'subject_type', 'subject_id', 'due_at', 'status', 'idempotency_key', 'context', 'attempts', 'claimed_at', 'finished_at'])]
#[UseFactory(ScheduledActionFactory::class)]
class ScheduledAction extends Model
{
    /** @use HasFactory<ScheduledActionFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<AutomationRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(AutomationRule::class, 'rule_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return HasMany<AutomationRun, $this>
     */
    public function runs(): HasMany
    {
        return $this->hasMany(AutomationRun::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rule_id' => 'integer',
            'subject_id' => 'integer',
            'due_at' => 'immutable_datetime',
            'status' => ScheduledActionStatus::class,
            'context' => 'array',
            'attempts' => 'integer',
            'claimed_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
        ];
    }
}
