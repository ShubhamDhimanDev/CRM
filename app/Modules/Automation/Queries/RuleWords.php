<?php

namespace App\Modules\Automation\Queries;

use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Automation\Data\ParamField;
use App\Modules\Automation\Enums\RunOutcome;
use Illuminate\Support\Str;

/**
 * The parts of rules and runs in words, for the automation pages. What is no
 * longer registered, because its module or extension is gone, is named after
 * its key.
 */
class RuleWords
{
    public function __construct(private readonly AutomationRegistry $registry) {}

    public function trigger(string $key): string
    {
        return ($this->registry->trigger($key) ?? $this->registry->recurringTrigger($key))?->label() ?? $this->fromKey($key);
    }

    public function condition(string $key): string
    {
        return $this->registry->condition($key)?->label() ?? $this->fromKey($key);
    }

    public function action(string $key): string
    {
        return $this->registry->action($key)?->label() ?? $this->fromKey($key);
    }

    /**
     * The parameters of a step that have a value, for example "Message: Invoice overdue".
     *
     * @param  array<string, mixed>  $params
     * @return list<array{label: string, value: string}>
     */
    public function details(string $actionKey, array $params): array
    {
        $details = [];

        foreach ($this->registry->action($actionKey)?->paramFields($params) ?? [] as $field) {
            $value = $this->valueOf($field, $params);

            if ($value !== null) {
                $details[] = ['label' => $field->label, 'value' => $value];
            }
        }

        return $details;
    }

    /**
     * Why a step did not run, in general words. The stored message is for
     * developers: that of a failure can hold SQL and values (REV-0011 finding
     * 7), so none of it is shown.
     */
    public function explanation(RunOutcome $outcome, ?string $message): ?string
    {
        if ($outcome === RunOutcome::Succeeded) {
            return null;
        }

        $message = (string) $message;

        return match ($outcome) {
            RunOutcome::Failed => __('An error stopped it. The error log of the server says more.'),
            RunOutcome::SkippedRuleInactive => __('The rule was switched off.'),
            RunOutcome::SkippedModuleDisabled => __('A module it needs is switched off or no longer installed.'),
            RunOutcome::SkippedCondition => preg_match('/^Condition \[([^\]]+)\]/', $message, $parts) === 1
                ? __('This was no longer true: :condition.', ['condition' => $this->condition($parts[1])])
                : __('A condition of the rule was no longer true.'),
            RunOutcome::SkippedGuard => match (true) {
                str_starts_with($message, 'The later step') => __('A later step of the same kind was due as well, so only that one ran.'),
                str_starts_with($message, 'The subject') && str_ends_with($message, 'no longer exists.') => __('The record no longer exists.'),
                str_starts_with($message, 'The subject has no time') => __('The record has no date to count from.'),
                str_starts_with($message, 'The step was due at'), str_starts_with($message, 'The anchor') => __('Its time had already passed.'),
                str_starts_with($message, 'The offset') => __('Its waiting time is not valid.'),
                default => __('It was not needed or not possible any more.'),
            },
        };
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function valueOf(ParamField $field, array $params): ?string
    {
        return array_key_exists($field->name, $params) ? $field->valueLabel($params[$field->name]) : null;
    }

    private function fromKey(string $key): string
    {
        return Str::ucfirst(str_replace('_', ' ', Str::after($key, '.')));
    }
}
