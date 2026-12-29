<?php

namespace App\Modules\Automation\Queries;

use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Automation\Data\ParamField;
use App\Modules\Automation\Data\StepOffset;
use App\Modules\Automation\Enums\ScheduledActionStatus;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\ScheduledAction;
use App\Modules\Platform\Contracts\ModuleRegistry;

/**
 * The rules as the admin page shows them (DES-0008 "Admin and permissions"),
 * by name, without archived ones and those that have a page of their own.
 *
 * @phpstan-type OffsetRow array{value: int|null, setting: string|null, unit: string, direction: string, anchor: string|null, at: string|null, businessDays: bool}
 * @phpstan-type FieldRow array{name: string, label: string, type: string, options: list<array{value: string, label: string}>, description: string|null, value: mixed}
 * @phpstan-type StepRow array{key: string, label: string, switchedOffModule: string|null, offset: OffsetRow|null, latestOnly: bool, details: list<array{label: string, value: string}>, fields: list<FieldRow>}
 */
class AutomationRules
{
    public function __construct(
        private readonly AutomationRegistry $registry,
        private readonly ModuleRegistry $modules,
        private readonly OffsetSettings $offsetSettings,
        private readonly RuleWords $words,
    ) {}

    /**
     * @return list<array{id: int, name: string, description: string|null, trigger: string, conditions: list<string>, steps: list<StepRow>, isActive: bool, isComplete: bool, switchedOffModules: list<string>, waiting: int}>
     */
    public function handle(): array
    {
        $waiting = ScheduledAction::query()
            ->whereIn('status', [ScheduledActionStatus::Pending, ScheduledActionStatus::Queued])
            ->groupBy('rule_id')
            ->selectRaw('rule_id, count(*) as steps_waiting')
            ->toBase()
            ->pluck('steps_waiting', 'rule_id');

        $rules = [];

        foreach (AutomationRule::query()->whereNull('archived_at')->orderBy('name')->orderBy('id')->get() as $rule) {
            if ($this->registry->isManaged($rule)) {
                continue;
            }

            $count = $waiting->get($rule->id);

            $rules[] = [
                'id' => $rule->id,
                'name' => $rule->name,
                'description' => $rule->description,
                'trigger' => $this->words->trigger($rule->trigger),
                'conditions' => array_map(fn (array $condition): string => $this->words->condition($condition['condition']), $rule->conditions ?? []),
                'steps' => array_map(fn (array $step): array => $this->step($rule, $step), $rule->steps),
                'isActive' => $rule->is_active,
                'isComplete' => $this->isComplete($rule),
                'switchedOffModules' => $this->switchedOffModules($rule),
                'waiting' => is_numeric($count) ? (int) $count : 0,
            ];
        }

        return $rules;
    }

    /**
     * @param  array{key: string, action: string, params: array<string, mixed>, offset?: array<string, mixed>, latest_only?: bool}  $step
     * @return StepRow
     */
    private function step(AutomationRule $rule, array $step): array
    {
        $action = $this->registry->action($step['action']);

        return [
            'key' => $step['key'],
            'label' => $this->words->action($step['action']),
            'switchedOffModule' => $action === null ? null : $this->switchedOff($action->module()),
            'offset' => isset($step['offset']) ? $this->offset($rule, StepOffset::fromArray($step['offset'])) : null,
            'latestOnly' => $step['latest_only'] ?? false,
            'details' => $this->words->details($step['action'], $step['params']),
            'fields' => array_map(fn (ParamField $field): array => [
                'name' => $field->name,
                'label' => $field->label,
                'type' => $field->type->value,
                'options' => $field->options,
                'description' => $field->description,
                'value' => $step['params'][$field->name] ?? null,
            ], $action?->paramFields($step['params']) ?? []),
        ];
    }

    /**
     * @return OffsetRow
     */
    private function offset(AutomationRule $rule, StepOffset $offset): array
    {
        return [
            'value' => $offset->amount ?? $this->offsetSettings->value((string) $offset->setting),
            'setting' => $offset->setting,
            'unit' => $offset->unit->value,
            'direction' => $offset->direction->value,
            'anchor' => $offset->isAnchoredOnTrigger() ? null : ($this->registry->trigger($rule->trigger)?->anchorLabel($offset->anchor) ?? $offset->anchor),
            'at' => $offset->at,
            'businessDays' => $offset->businessDays,
        ];
    }

    /**
     * Whether everything the rule uses is still registered; else it cannot be changed.
     */
    private function isComplete(AutomationRule $rule): bool
    {
        if (! $this->registry->hasTrigger($rule->trigger) || ! $this->modules->has($rule->module())) {
            return false;
        }

        foreach ($rule->conditions ?? [] as $condition) {
            if ($this->registry->condition($condition['condition']) === null) {
                return false;
            }
        }

        foreach ($rule->steps as $step) {
            if ($this->registry->action($step['action']) === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * The modules that stop the whole rule while they are off. That of a
     * step's action stops only the step.
     *
     * @return list<string>
     */
    private function switchedOffModules(AutomationRule $rule): array
    {
        $modules = [$rule->module(), $this->registry->triggerModule($rule->trigger)];

        foreach ($rule->conditions ?? [] as $condition) {
            $modules[] = $this->registry->condition($condition['condition'])?->module();
        }

        $labels = array_map(fn (?string $module): ?string => $module === null ? null : $this->switchedOff($module), array_unique($modules));

        return array_values(array_filter($labels, fn (?string $label): bool => $label !== null));
    }

    /**
     * The name of the module when it is installed but off.
     */
    private function switchedOff(string $module): ?string
    {
        if (! $this->modules->has($module) || $this->modules->isEnabled($module)) {
            return null;
        }

        return __($this->modules->label($module));
    }
}
