<?php

namespace App\Modules\Automation\Actions;

use App\Models\User;
use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Automation\Data\RuleData;
use App\Modules\Automation\Data\StepOffset;
use App\Modules\Automation\Enums\OffsetDirection;
use App\Modules\Automation\Enums\OffsetUnit;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\ScheduledAction;
use App\Modules\Automation\Queries\OffsetSettings;
use App\Modules\Platform\Contracts\ModuleRegistry;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates the rule with the given key (DES-0008 N3): the entry
 * point for packs, client extensions and the admin page.
 *
 * The rule is validated against the registry: its trigger, conditions and
 * actions must be registered and each condition's and step's parameters
 * must pass that entry's `paramRules()`; only declared parameters are
 * stored. The key's module part must be a registered module. A timed step
 * has an `offset` (`Data\StepOffset`): a whole number up to its unit's
 * limit or a reference to a whole-number setting, a unit, a direction, an anchor the trigger declares
 * (or `trigger`), and for days and weeks an optional local time `at`; for
 * days optionally `business_days`. A timed step can be `latest_only`: after
 * an outage only the latest of the steps with its action still runs.
 *
 * The change is audited by the model (`automation.rule.created`,
 * `automation.rule.updated`, actor resolved by `RecordAudit`) and refreshes
 * the cached active rules after commit. Switching a rule off cancels its
 * unfinished steps for good (`ScheduledAction::cancel()`), also those
 * waiting for a retry. The caller authorises `automation.rule.update`.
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
        private readonly OffsetSettings $offsetSettings,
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
            'steps.*.offset.direction.in' => __('A step can only run before a time the trigger declares, such as the start of a booking, not before the trigger itself.'),
        ], $this->paramLabels($data->steps))->validate();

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
                ScheduledAction::cancel(ScheduledAction::query()->where('rule_id', $rule->id));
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
            'trigger' => ['required', 'string', Rule::in([...array_keys($this->registry->triggers()), ...array_keys($this->registry->recurringTriggers())])],
            'conditions' => ['present', 'array', 'list'],
            'conditions.*' => ['array', 'required_array_keys:condition'],
            'conditions.*.condition' => ['required', 'string', Rule::in(array_keys($this->registry->conditions()))],
            'conditions.*.params' => ['sometimes', 'array'],
            'steps' => ['required', 'array', 'list', 'min:1'],
            'steps.*' => ['array', 'required_array_keys:key,action'],
            'steps.*.key' => ['required', 'string', 'max:64', 'regex:'.self::STEP_KEY_PATTERN, 'distinct'],
            'steps.*.action' => ['required', 'string', Rule::in(array_keys($this->registry->actions()))],
            'steps.*.params' => ['sometimes', 'array'],
            'steps.*.offset' => ['sometimes', 'array'],
            'steps.*.latest_only' => ['sometimes', 'boolean:strict'],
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

            if (is_array($step['offset'] ?? null)) {
                $rules = [...$rules, ...$this->offsetRules($index, $step['offset'], $input['trigger'] ?? null)];
            } else {
                $rules["steps.{$index}.latest_only"] = ['sometimes', 'boolean:strict', 'declined'];
            }
        }

        return $rules;
    }

    /**
     * The names of the step parameters, for the error messages.
     *
     * @param  list<array{key: string, action: string, params?: array<string, mixed>, offset?: array<string, mixed>, latest_only?: bool}>  $steps
     * @return array<string, string>
     */
    private function paramLabels(array $steps): array
    {
        $labels = [];

        foreach ($steps as $index => $step) {
            foreach ($this->registry->action($step['action'])?->paramFields($step['params'] ?? []) ?? [] as $field) {
                $labels["steps.{$index}.params.{$field->name}"] = Str::lower($field->label);
            }
        }

        return $labels;
    }

    /**
     * The rules of one step's offset (DES-0008 "Offsets, timezone and business days").
     *
     * @param  array<array-key, mixed>  $offset
     * @return array<string, mixed>
     */
    private function offsetRules(int $index, array $offset, mixed $trigger): array
    {
        $prefix = "steps.{$index}.offset";
        $unit = OffsetUnit::tryFrom(is_string($offset['unit'] ?? null) ? $offset['unit'] : '');
        $onTrigger = ($offset['anchor'] ?? StepOffset::TRIGGER_ANCHOR) === StepOffset::TRIGGER_ANCHOR;

        return [
            "{$prefix}.value" => ['required', $this->offsetValueRule($unit)],
            "{$prefix}.unit" => ['required', Rule::enum(OffsetUnit::class)],
            "{$prefix}.direction" => [
                'required',
                Rule::enum(OffsetDirection::class),
                ...($onTrigger ? [Rule::in([OffsetDirection::After->value])] : []),
            ],
            "{$prefix}.anchor" => ['sometimes', 'string', Rule::in(is_string($trigger) ? $this->registry->anchorsOf($trigger) : [StepOffset::TRIGGER_ANCHOR])],
            "{$prefix}.at" => $unit?->isCalendar() === true
                ? ['sometimes', 'nullable', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/']
                : ['prohibited'],
            "{$prefix}.business_days" => $unit === OffsetUnit::Days
                ? ['sometimes', 'boolean:strict']
                : ['sometimes', 'boolean:strict', 'declined'],
        ];
    }

    /**
     * An offset value is a whole number from 0 to the unit's limit, or
     * `{"setting": "<group key>.<field>"}` naming a registered setting that
     * holds a whole number (N7); its value is checked against the limit when
     * a step is planned. An unknown unit is refused by the unit's own rule.
     */
    private function offsetValueRule(?OffsetUnit $unit): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($unit): void {
            if (is_int($value)) {
                $max = ($unit ?? OffsetUnit::Minutes)->maxValue();

                if ($value < 0 || $value > $max) {
                    $fail(__('The waiting time must be between 0 and :max.', ['max' => (string) $max]));
                }

                return;
            }

            if (is_array($value) && array_keys($value) === ['setting'] && is_string($value['setting'])) {
                if (! $this->offsetSettings->isWholeNumber($value['setting'])) {
                    $fail(__('The offset refers to ":setting", which is not a setting that holds a whole number.', ['setting' => $value['setting']]));
                }

                return;
            }

            $fail(__('The offset must be a whole number or a setting reference.'));
        };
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
     * Steps with their declared parameters, and the normalised offset of timed steps.
     *
     * @param  list<array{key: string, action: string, params?: array<string, mixed>, offset?: array<string, mixed>, latest_only?: bool}>  $steps
     * @return list<array{key: string, action: string, params: array<string, mixed>, offset?: array<string, mixed>, latest_only?: bool}>
     */
    private function stepsOf(array $steps): array
    {
        return array_map(function (array $step): array {
            $stored = [
                'key' => $step['key'],
                'action' => $step['action'],
                'params' => $this->declaredParams($step['params'] ?? [], $this->registry->action($step['action'])?->paramRules() ?? []),
            ];

            if (isset($step['offset'])) {
                $stored['offset'] = StepOffset::fromArray($step['offset'])->toArray();
            }

            if (($step['latest_only'] ?? false) === true) {
                $stored['latest_only'] = true;
            }

            return $stored;
        }, $steps);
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
