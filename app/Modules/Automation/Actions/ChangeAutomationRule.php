<?php

namespace App\Modules\Automation\Actions;

use App\Models\User;
use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Automation\Data\ParamField;
use App\Modules\Automation\Data\RuleData;
use App\Modules\Automation\Enums\OffsetUnit;
use App\Modules\Automation\Enums\ParamFieldType;
use App\Modules\Automation\Models\AutomationRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes when the steps of a rule run and with what (DES-0008 "Admin and
 * permissions"): the waiting times, unless a setting holds them, and the
 * parameters that have a field. Everything else of the rule stays as the pack
 * made it. Steps that are planned already keep their time and values. The
 * caller authorises `automation.rule.update`.
 */
class ChangeAutomationRule
{
    public function __construct(
        private readonly AutomationRegistry $registry,
        private readonly SaveAutomationRule $saveAutomationRule,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $changes  One per step, in the order of the rule: `key`, `offset` and `params`
     *
     * @throws ValidationException keyed `rule` or by the field, such as `steps.0.offset.value`
     */
    public function handle(User $actor, AutomationRule $rule, array $changes): AutomationRule
    {
        return DB::transaction(function () use ($actor, $rule, $changes): AutomationRule {
            $rule = AutomationRule::query()->whereNull('archived_at')->lockForUpdate()->findOrFail($rule->id);

            if (array_column($rule->steps, 'key') !== array_column($changes, 'key')) {
                throw ValidationException::withMessages(['rule' => __('This rule was changed meanwhile. Reload the page and try again.')]);
            }

            $steps = [];

            foreach ($rule->steps as $index => $step) {
                $steps[] = $this->changed($index, $step, $changes[$index]);
            }

            return $this->saveAutomationRule->handle($actor, new RuleData(
                key: $rule->key,
                name: $rule->name,
                trigger: $rule->trigger,
                conditions: $rule->conditions ?? [],
                steps: $steps,
                isActive: $rule->is_active,
                description: $rule->description,
            ));
        });
    }

    /**
     * @param  array{key: string, action: string, params: array<string, mixed>, offset?: array<string, mixed>, latest_only?: bool}  $step
     * @param  array<string, mixed>  $change
     * @return array{key: string, action: string, params: array<string, mixed>, offset?: array<string, mixed>, latest_only?: bool}
     *
     * @throws ValidationException when a choice is not on offer
     */
    private function changed(int $index, array $step, array $change): array
    {
        $params = is_array($change['params'] ?? null) ? $change['params'] : [];

        foreach ($this->registry->action($step['action'])?->paramFields($step['params']) ?? [] as $field) {
            if (! array_key_exists($field->name, $params)) {
                continue;
            }

            $step['params'][$field->name] = $this->value($field, $params[$field->name], "steps.{$index}.params.{$field->name}");
        }

        $offset = $step['offset'] ?? null;

        if ($offset !== null && is_int($offset['value'] ?? null) && is_array($change['offset'] ?? null)) {
            $unit = $change['offset']['unit'] ?? null;
            $isCalendar = is_string($unit) && OffsetUnit::tryFrom($unit)?->isCalendar() === true;

            $step['offset'] = [
                ...$offset,
                'value' => $change['offset']['value'] ?? null,
                'unit' => $unit,
                'at' => $isCalendar ? ($change['offset']['at'] ?? null) : null,
                'business_days' => $unit === OffsetUnit::Days->value && ($change['offset']['business_days'] ?? false) === true,
            ];
        }

        return $step;
    }

    /**
     * @throws ValidationException
     */
    private function value(ParamField $field, mixed $value, string $errorKey): mixed
    {
        if ($field->type === ParamFieldType::Select && $value !== null && ! in_array($value, array_column($field->options, 'value'), true)) {
            throw ValidationException::withMessages([$errorKey => __('Choose one from the list.')]);
        }

        return $value;
    }
}
