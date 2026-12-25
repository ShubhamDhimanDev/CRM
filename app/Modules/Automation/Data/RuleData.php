<?php

namespace App\Modules\Automation\Data;

/**
 * An automation rule to save with `Actions\SaveAutomationRule` (DES-0008
 * N3): from a pack's `automation` section, a client extension or the admin
 * page. The key is the rule's stable slug and the pack record key.
 */
final readonly class RuleData
{
    /**
     * @param  string  $key  `<module-key>.<snake_case>`, for example `quotes.follow_up_tasks`; the rule is skipped while that module is disabled
     * @param  string  $name  Shown to administrators
     * @param  string  $trigger  A registered trigger key
     * @param  list<array{condition: string, params?: array<string, mixed>}>  $conditions  All must pass
     * @param  list<array{key: string, action: string, params?: array<string, mixed>, offset?: array<string, mixed>, latest_only?: bool}>  $steps  Step keys are slugs unique within the rule; a timed step has an `offset` (`StepOffset`) and, with `latest_only`, is skipped when a later step of the rule with the same action is due as well
     * @param  bool  $isActive  Switching a rule off cancels its pending steps
     * @param  string|null  $description  One sentence for administrators
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $trigger,
        public array $conditions = [],
        public array $steps = [],
        public bool $isActive = true,
        public ?string $description = null,
    ) {}

    /**
     * The values in the shape the validator checks.
     *
     * @return array{key: string, name: string, description: string|null, trigger: string, conditions: list<array<string, mixed>>, steps: list<array<string, mixed>>, is_active: bool}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'name' => $this->name,
            'description' => $this->description,
            'trigger' => $this->trigger,
            'conditions' => $this->conditions,
            'steps' => $this->steps,
            'is_active' => $this->isActive,
        ];
    }
}
