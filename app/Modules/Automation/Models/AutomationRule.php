<?php

namespace App\Modules\Automation\Models;

use App\Models\User;
use App\Modules\Automation\Database\Factories\AutomationRuleFactory;
use App\Modules\Automation\Queries\ActiveRules;
use App\Modules\Platform\Contracts\Concerns\ComparesJsonContent;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An automation rule stored as data (DES-0008 N3): a trigger, conditions
 * that must all pass and the steps to run.
 *
 * Written by `Actions\SaveAutomationRule`, which validates it against the
 * registry. Every change is audited (`automation.rule.created`,
 * `automation.rule.updated`) and refreshes the cached active rules.
 * Morph alias `automation.rule`.
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string|null $description
 * @property string $trigger
 * @property list<array{condition: string, params: array<string, mixed>}>|null $conditions
 * @property list<array{key: string, action: string, params: array<string, mixed>, offset?: array<string, mixed>, latest_only?: bool}> $steps
 * @property bool $is_active
 * @property CarbonImmutable|null $archived_at
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $updater
 */
#[Fillable(['key', 'name', 'description', 'trigger', 'conditions', 'steps', 'is_active', 'archived_at', 'updated_by'])]
#[UseFactory(AutomationRuleFactory::class)]
class AutomationRule extends Model
{
    /** @use HasFactory<AutomationRuleFactory> */
    use ComparesJsonContent, HasFactory, RecordsAudit;

    protected static function booted(): void
    {
        static::saved(fn () => ActiveRules::refresh());
        static::deleted(fn () => ActiveRules::refresh());
    }

    /**
     * The key of the module the rule belongs to: the first part of its key
     * (`quotes.follow_up_tasks` -> `quotes`). The rule is skipped while that
     * module is disabled, so an extension's rules stop with the extension.
     */
    public function module(): string
    {
        return explode('.', $this->key, 2)[0];
    }

    /**
     * The step with the given key, or null.
     *
     * @return array{key: string, action: string, params: array<string, mixed>, offset?: array<string, mixed>, latest_only?: bool}|null
     */
    public function step(string $key): ?array
    {
        foreach ($this->steps as $step) {
            if ($step['key'] === $key) {
                return $step;
            }
        }

        return null;
    }

    /**
     * Whether the rule runs: switched on and not archived.
     */
    public function isRunnable(): bool
    {
        return $this->is_active && $this->archived_at === null;
    }

    /**
     * Rules that are switched on and not archived.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function runnable(Builder $query): void
    {
        $query->where('is_active', true)->whereNull('archived_at');
    }

    /**
     * The user who saved the rule last; null when seeded by a pack.
     *
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * @return HasMany<ScheduledAction, $this>
     */
    public function scheduledActions(): HasMany
    {
        return $this->hasMany(ScheduledAction::class, 'rule_id');
    }

    /**
     * @return HasMany<AutomationRun, $this>
     */
    public function runs(): HasMany
    {
        return $this->hasMany(AutomationRun::class, 'rule_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'conditions' => 'array',
            'steps' => 'array',
            'is_active' => 'boolean',
            'archived_at' => 'immutable_datetime',
            'updated_by' => 'integer',
        ];
    }
}
