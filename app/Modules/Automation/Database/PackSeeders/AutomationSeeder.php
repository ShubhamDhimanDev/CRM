<?php

namespace App\Modules\Automation\Database\PackSeeders;

use App\Modules\Automation\Actions\SaveAutomationRule;
use App\Modules\Automation\AutomationModule;
use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Automation\Data\RuleData;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Platform\Contracts\PackSectionSeeder;
use App\Modules\Platform\Data\PackContext;
use App\Modules\Platform\Data\SeededRecord;

/**
 * The `automation` pack section (DES-0006, DES-0008 N3): record key = rule
 * key, an item has the values of `RuleData`. A rule waits while a trigger,
 * condition or action it uses is not registered, because the module that
 * brings it is not built or installed yet. An existing rule is adopted as it
 * is.
 */
class AutomationSeeder implements PackSectionSeeder
{
    public function __construct(
        private readonly AutomationRegistry $registry,
        private readonly SaveAutomationRule $saveAutomationRule,
    ) {}

    public static function section(): string
    {
        return 'automation';
    }

    public static function module(): string
    {
        return AutomationModule::key();
    }

    /**
     * The shape only: `SaveAutomationRule` checks the values against the
     * registry, once everything the rule uses is there.
     */
    public function rules(): array
    {
        return [
            'key' => ['max:64', 'regex:'.AutomationRegistry::KEY_PATTERN],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:255'],
            'trigger' => ['required', 'string'],
            'conditions' => ['present', 'array', 'list'],
            'conditions.*.condition' => ['required', 'string'],
            'steps' => ['required', 'array', 'list'],
            'steps.*.key' => ['required', 'string'],
            'steps.*.action' => ['required', 'string'],
            'is_active' => ['sometimes', 'boolean:strict'],
        ];
    }

    public function recordKey(array $item): string
    {
        return (string) $item['key'];
    }

    public function pendingReason(array $item): ?string
    {
        if (! $this->registry->hasTrigger((string) $item['trigger'])) {
            return "the trigger [{$item['trigger']}] does not exist yet";
        }

        foreach ($item['conditions'] as $condition) {
            if ($this->registry->condition($condition['condition']) === null) {
                return "the condition [{$condition['condition']}] does not exist yet";
            }
        }

        foreach ($item['steps'] as $step) {
            if ($this->registry->action($step['action']) === null) {
                return "the action [{$step['action']}] does not exist yet";
            }
        }

        return null;
    }

    public function find(array $item): ?SeededRecord
    {
        $rule = AutomationRule::query()->where('key', $item['key'])->first();

        return $rule === null ? null : SeededRecord::of($rule);
    }

    public function create(array $item, PackContext $context): SeededRecord
    {
        return SeededRecord::of($this->saveAutomationRule->handle(null, new RuleData(
            key: (string) $item['key'],
            name: (string) $item['name'],
            trigger: (string) $item['trigger'],
            conditions: $item['conditions'],
            steps: $item['steps'],
            isActive: $item['is_active'] ?? true,
            description: (string) $item['description'],
        )));
    }
}
