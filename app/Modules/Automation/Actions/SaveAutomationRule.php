<?php

namespace App\Modules\Automation\Actions;

use App\Models\User;
use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Automation\Data\RuleData;
use App\Modules\Automation\Enums\ScheduledActionStatus;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\ScheduledAction;
use App\Modules\Platform\Contracts\ModuleRegistry;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates the rule with the given key (DES-0008 N3): the entry
 * point for packs, client extensions and the admin page.
 *
 * The rule is validated against the registry: its trigger, conditions and
 * actions must be registered and each condition's and step's parameters
 * must pass that entry's `paramRules()`; only declared parameters are
 * stored. The key's module part must be a registered module. Timed steps
 * (an `offset`) are refused until TASK-0038 adds them.
 *
 * The change is audited by the model (`automation.rule.created`,
 * `automation.rule.updated`, actor resolved by `RecordAudit`) and refreshes
 * the cached active rules after commit. Switching a rule off cancels its
 * pending steps; steps already queued are skipped when they run. The caller
 * authorises `automation.rule.update`.
 */
class SaveAutomationRule
{
    /**
     * A step key: a snake_case slug.
     */
    private const string STEP_KEY_PATTERN = '/^[a-z][a-z0-9]*(?:_[a-z0-9]+)*$/';

    public function __construct(
        private readonly AutomationRegistry $registry,
        private readonly ModuleRegistry $modules,
    ) {}

    /**
     * @param  User|null  $actor  The user making the change; null for packs and other system work
     *
     * @throws ValidationException when the rule is malformed or names an unregistered trigger, condition or action
     */
    public function handle(?User $actor, RuleData $data): AutomationRule
    {
        $input = $data->toArray();

        $validated = Validator::make($input, $this->rules($input), [
            'steps.*.offset.prohibited' => __('Timed steps are not available yet.'),
        ])->validate();

        return DB::transaction(function () use ($actor, $validated): AutomationRule {
            $rule = AutomationRule::query()->where('key', $validated['key'])->lockForUpdate()->first()
                ?? new AutomationRule(['key' => $validated['key']]);

            $wasActive = $rule->exists && $rule->is_active;

            $rule->fill([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'trigger' => $validated['trigger'],
                'conditions' => $this->conditionsOf($validated['conditions'] ?? []),
                'steps' => $this->stepsOf($validated['steps']),
                'is_active' => $validated['is_active'],
            ]);

            if ($rule->isDirty()) {
                $rule->updated_by = $actor?->id;
                $rule->save();
            }

            if ($wasActive && ! $rule->is_active) {
                ScheduledAction::query()
                    ->where('rule_id', $rule->id)
                    ->where('status', ScheduledActionStatus::Pending)
                    ->update(['status' => ScheduledActionStatus::Cancelled, 'finished_at' => CarbonImmutable::now('UTC')]);
            }

            return $rule;
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function rules(array $input): array
    {
        $rules = [
            'key' => ['required', 'string', 'max:64', 'regex:'.AutomationRegistry::KEY_PATTERN, $this->installedModuleRule()],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'trigger' => ['required', 'string', Rule::in(array_keys($this->registry->triggers()))],
            'conditions' => ['present', 'array', 'list'],
            'conditions.*' => ['array', 'required_array_keys:condition'],
            'conditions.*.condition' => ['required', 'string', Rule::in(array_keys($this->registry->conditions()))],
            'conditions.*.params' => ['sometimes', 'array'],
            'steps' => ['required', 'array', 'list', 'min:1'],
            'steps.*' => ['array', 'required_array_keys:key,action'],
            'steps.*.key' => ['required', 'string', 'max:64', 'regex:'.self::STEP_KEY_PATTERN, 'distinct'],
            'steps.*.action' => ['required', 'string', Rule::in(array_keys($this->registry->actions()))],
            'steps.*.params' => ['sometimes', 'array'],
            'steps.*.offset' => ['prohibited'],
            'is_active' => ['required', 'boolean'],
        ];

        foreach ($this->listOf($input['conditions'] ?? null) as $index => $condition) {
            $entry = is_string($condition['condition'] ?? null) ? $this->registry->condition($condition['condition']) : null;

            foreach ($entry?->paramRules() ?? [] as $param => $paramRules) {
                $rules["conditions.{$index}.params.{$param}"] = $paramRules;
            }
        }

        foreach ($this->listOf($input['steps'] ?? null) as $index => $step) {
            $entry = is_string($step['action'] ?? null) ? $this->registry->action($step['action']) : null;

            foreach ($entry?->paramRules() ?? [] as $param => $paramRules) {
                $rules["steps.{$index}.params.{$param}"] = $paramRules;
            }
        }

        return $rules;
    }

    /**
     * The rule key's module part must be a registered module, else the
     * rule would be skipped on every trigger.
     */
    private function installedModuleRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $module = is_string($value) ? explode('.', $value, 2)[0] : '';

            if (! $this->modules->has($module)) {
                $fail(__('The rule key must start with the key of an installed module; there is no ":module" module.', ['module' => $module]));
            }
        };
    }

    /**
     * @param  list<array{condition: string, params?: array<string, mixed>}>  $conditions
     * @return list<array{condition: string, params: array<string, mixed>}>
     */
    private function conditionsOf(array $conditions): array
    {
        return array_map(fn (array $condition): array => [
            'condition' => $condition['condition'],
            'params' => $this->declaredParams($condition['params'] ?? [], $this->registry->condition($condition['condition'])?->paramRules() ?? []),
        ], $conditions);
    }

    /**
     * @param  list<array{key: string, action: string, params?: array<string, mixed>}>  $steps
     * @return list<array{key: string, action: string, params: array<string, mixed>}>
     */
    private function stepsOf(array $steps): array
    {
        return array_map(fn (array $step): array => [
            'key' => $step['key'],
            'action' => $step['action'],
            'params' => $this->declaredParams($step['params'] ?? [], $this->registry->action($step['action'])?->paramRules() ?? []),
        ], $steps);
    }

    /**
     * The parameters whose top-level name has a rule.
     *
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>  $paramRules
     * @return array<string, mixed>
     */
    private function declaredParams(array $params, array $paramRules): array
    {
        $names = array_unique(array_map(fn (string $name): string => explode('.', $name, 2)[0], array_keys($paramRules)));

        return Arr::only($params, $names);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function listOf(mixed $items): array
    {
        return is_array($items) ? array_filter($items, is_array(...)) : [];
    }
}
