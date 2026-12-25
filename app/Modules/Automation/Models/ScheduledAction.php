<?php

namespace App\Modules\Automation\Models;

use App\Modules\Automation\Database\Factories\ScheduledActionFactory;
use App\Modules\Automation\Enums\ScheduledActionStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;

/**
 * One rule step planned for a subject (DES-0008 N1, N4): engine
 * bookkeeping, written only by Automation's jobs. Morph alias
 * `automation.scheduled_action`.
 *
 * `context` holds the trigger data, for a step relative to a declared
 * anchor the anchor and its time when planned (`anchor`, `anchor_at`),
 * and a snapshot of the rule's conditions and the step's parameters taken
 * when the step was planned, so editing a rule affects only steps planned
 * afterwards. `due_at` is UTC.
 *
 * `claim_token` is renewed on every claim and carried by the job, so only
 * the job of the latest claim can run or finish the step.
 *
 * Finished rows (`done`, `skipped`, `cancelled`) are pruned 90 days after
 * they last changed (`model:prune`, scheduled by the Automation provider);
 * `failed` rows are kept for the admins to see.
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
 * @property array{trigger?: string, occurrence?: string, occurred_at?: string, anchor?: string, anchor_at?: string|null, conditions?: list<array{condition: string, params: array<string, mixed>}>, params?: array<string, mixed>, latest_only?: bool}|null $context
 * @property int $attempts
 * @property CarbonImmutable|null $claimed_at
 * @property string|null $claim_token
 * @property CarbonImmutable|null $cancel_requested_at Cancelled while running: the run may finish, but is not retried
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $failure_announced_at When `AutomationRuleFailed` was dispatched for a failed step
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read AutomationRule $rule
 * @property-read Model|null $subject
 */
#[Fillable(['rule_id', 'step', 'action', 'subject_type', 'subject_id', 'due_at', 'status', 'idempotency_key', 'context', 'attempts', 'claimed_at', 'claim_token', 'cancel_requested_at', 'finished_at', 'failure_announced_at'])]
#[UseFactory(ScheduledActionFactory::class)]
class ScheduledAction extends Model
{
    /** @use HasFactory<ScheduledActionFactory> */
    use HasFactory, MassPrunable;

    /**
     * Finished steps are kept this many days after they last changed.
     */
    public const int RETENTION_DAYS = 90;

    /**
     * Steps that are `done`, `skipped` or `cancelled` and unchanged for 90 days.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()
            ->whereIn('status', [ScheduledActionStatus::Done, ScheduledActionStatus::Skipped, ScheduledActionStatus::Cancelled])
            ->where('updated_at', '<', now()->subDays(self::RETENTION_DAYS));
    }

    /**
     * Cancels the unfinished steps of the query, deciding in one statement,
     * so a step that starts or stops running meanwhile is never missed. `pending` and
     * `queued` steps become `cancelled`; a `running` one may finish its
     * current attempt but is not retried.
     *
     * @param  Builder<ScheduledAction>  $steps
     * @return int The number of steps cancelled, running ones included
     */
    public static function cancel(Builder $steps): int
    {
        $now = CarbonImmutable::now('UTC');
        $running = ScheduledActionStatus::Running->value;
        $cancelled = ScheduledActionStatus::Cancelled->value;

        return DB::transaction(function () use ($steps, $now, $running, $cancelled): int {
            $count = (clone $steps)
                ->whereIn('status', [ScheduledActionStatus::Pending, ScheduledActionStatus::Queued, ScheduledActionStatus::Running])
                ->update([
                    'cancel_requested_at' => $now,
                    'status' => DB::raw("CASE WHEN status = '{$running}' THEN status ELSE '{$cancelled}' END"),
                ]);

            $steps
                ->where('status', ScheduledActionStatus::Cancelled)
                ->whereNull('finished_at')
                ->update(['finished_at' => $now]);

            return $count;
        });
    }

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
            'cancel_requested_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'failure_announced_at' => 'immutable_datetime',
        ];
    }
}
