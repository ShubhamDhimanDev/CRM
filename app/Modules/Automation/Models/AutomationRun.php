<?php

namespace App\Modules\Automation\Models;

use App\Modules\Automation\Database\Factories\AutomationRunFactory;
use App\Modules\Automation\Enums\RunOutcome;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One attempt to run a rule step and its outcome: the append-only run log
 * (DES-0008). No created_at/updated_at: `ran_at` is the attempt time with
 * millisecond precision. Pruned after 90 days. Morph alias `automation.run`.
 *
 * @property int $id
 * @property int $rule_id
 * @property int|null $scheduled_action_id
 * @property string $step
 * @property string $action
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property RunOutcome $outcome
 * @property string|null $message
 * @property int|null $duration_ms
 * @property CarbonImmutable $ran_at
 * @property-read AutomationRule $rule
 * @property-read ScheduledAction|null $scheduledAction
 */
#[Fillable(['rule_id', 'scheduled_action_id', 'step', 'action', 'subject_type', 'subject_id', 'outcome', 'message', 'duration_ms', 'ran_at'])]
#[UseFactory(AutomationRunFactory::class)]
class AutomationRun extends Model
{
    /** @use HasFactory<AutomationRunFactory> */
    use HasFactory, MassPrunable;

    /**
     * Run log rows are kept this many days.
     */
    public const int RETENTION_DAYS = 90;

    public $timestamps = false;

    /**
     * Rows older than 90 days (`model:prune`, scheduled by the Automation provider).
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('ran_at', '<', now()->subDays(self::RETENTION_DAYS));
    }

    /**
     * @return BelongsTo<AutomationRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(AutomationRule::class, 'rule_id');
    }

    /**
     * @return BelongsTo<ScheduledAction, $this>
     */
    public function scheduledAction(): BelongsTo
    {
        return $this->belongsTo(ScheduledAction::class);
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
            'scheduled_action_id' => 'integer',
            'subject_id' => 'integer',
            'outcome' => RunOutcome::class,
            'duration_ms' => 'integer',
            'ran_at' => 'immutable_datetime',
        ];
    }
}
