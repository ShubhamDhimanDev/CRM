<?php

namespace App\Modules\Activities\Automation;

use App\Models\User;
use App\Modules\Activities\Actions\CreateTask;
use App\Modules\Activities\Actions\TaskRules;
use App\Modules\Activities\ActivitiesModule;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Activities\Data\Settings\TaskTypesSettings;
use App\Modules\Activities\Data\TaskData;
use App\Modules\Activities\Data\TaskOrigin;
use App\Modules\Automation\Contracts\Action;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Automation\Data\ActionContext;
use App\Modules\Automation\Data\ParamField;
use App\Modules\Automation\Enums\ParamFieldType;
use App\Modules\Platform\Contracts\Settings;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * The rule step "create a task" (DES-0008 "Actions", #37) for the user who
 * has the record: the deal's owner, also when the step is about a part of
 * the deal such as a quote. It is skipped while nobody active has it.
 */
class CreateTaskStep implements Action
{
    /**
     * A year of working days.
     */
    private const int DUE_DAYS_MAX = 260;

    public function __construct(
        private readonly TimelineTargetRegistry $targets,
        private readonly Settings $settings,
        private readonly CreateTask $createTask,
    ) {}

    public function key(): string
    {
        return 'activities.create_task';
    }

    public function label(): string
    {
        return __('Create a task');
    }

    public function module(): string
    {
        return ActivitiesModule::key();
    }

    public function subjectTypes(): array
    {
        return $this->targets->ownedAliases();
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function paramRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:'.TaskRules::TITLE_MAX],
            'type' => ['required', 'string', Rule::in(array_column($this->types(), 'value'))],
            'due_days' => ['required', 'integer', 'between:0,'.self::DUE_DAYS_MAX],
        ];
    }

    public function paramFields(array $params): array
    {
        return [
            new ParamField('title', __('Task')),
            new ParamField('type', __('Type'), ParamFieldType::Select, $this->types()),
            new ParamField('due_days', __('Business days to do it'), ParamFieldType::Number, description: __('With 0 the task is due on the day it is created.')),
        ];
    }

    public function guard(Model $subject, array $params, array $context): bool
    {
        return $this->ownerId($subject) !== null;
    }

    public function handle(Model $subject, array $params, ActionContext $context): void
    {
        $record = $this->targets->recordOf($subject);
        $types = $this->types();
        $clock = Clock::fromSettings($this->settings);

        $this->createTask->handle(
            null,
            new TaskData(
                title: $params['title'],
                // The type may have been removed since the rule was saved.
                type: in_array($params['type'], array_column($types, 'value'), true) ? $params['type'] : $types[0]['value'],
                ownerId: $this->ownerId($subject),
                dueAt: $clock->atLocalTime($clock->addBusinessDays($clock->now(), $params['due_days']), '12:00'),
                contextType: $record?->getMorphClass(),
                contextId: $record === null ? null : (int) $record->getKey(),
            ),
            new TaskOrigin($context->ruleKey, $context->idempotencyKey),
        );
    }

    /**
     * The active user who has the record.
     */
    private function ownerId(Model $subject): ?int
    {
        $record = $this->targets->recordOf($subject);
        $ownerId = $record === null ? null : $this->targets->forRecord($record)?->ownerIdOf($record);

        return $ownerId !== null && User::query()->whereKey($ownerId)->whereNull('deactivated_at')->exists() ? $ownerId : null;
    }

    /**
     * @return non-empty-list<array{value: string, label: string}>
     */
    private function types(): array
    {
        $types = array_map(
            fn (array $type): array => ['value' => $type['key'], 'label' => $type['label']],
            $this->settings->get(TaskTypesSettings::class)->options(),
        );

        return $types === [] ? [['value' => 'other', 'label' => __('Other')]] : $types;
    }
}
