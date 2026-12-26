<?php

namespace App\Modules\Automation\Queries;

use App\Models\User;
use App\Modules\Automation\Contracts\RecordSubjects;
use App\Modules\Automation\Enums\RunOutcome;
use App\Modules\Automation\Enums\ScheduledActionStatus;
use App\Modules\Automation\Models\AutomationRun;
use App\Modules\Automation\Models\AutomationSchedule;
use App\Modules\Automation\Models\ScheduledAction;
use App\Modules\Platform\Queries\RecordReferences;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * What the rules did and what they still will do (DES-0008 "Admin and
 * permissions"), for holders of `automation.run.view`. They see every row,
 * but the name of a record only when they may view it, and never an error
 * message.
 *
 * @phpstan-type LogRow array{id: int, rule: string, step: string, details: list<array{label: string, value: string}>, record: array{type: string, title: string|null, url: string|null}|null, plannedAt: string|null, ranAt: string|null, state: string, explanation: string|null}
 */
class AutomationLog
{
    public const string VIEW_PERMISSION = 'automation.run.view';

    public const int PER_PAGE = 25;

    /**
     * The outcomes behind each result people can choose.
     *
     * @var array<string, list<RunOutcome>>
     */
    public const array RESULTS = [
        'succeeded' => [RunOutcome::Succeeded],
        'skipped' => [RunOutcome::SkippedCondition, RunOutcome::SkippedGuard, RunOutcome::SkippedModuleDisabled, RunOutcome::SkippedRuleInactive],
        'failed' => [RunOutcome::Failed],
    ];

    public function __construct(
        private readonly RuleWords $words,
        private readonly RecordReferences $recordReferences,
        private readonly RecordSubjects $recordSubjects,
    ) {}

    /**
     * What ran, newest first.
     *
     * @param  key-of<self::RESULTS>|null  $result
     * @return array{data: list<LogRow>, prev_page_url: string|null, next_page_url: string|null}
     */
    public function runs(User $user, ?int $ruleId, ?string $result): array
    {
        $page = AutomationRun::query()
            ->with(['rule:id,name', 'scheduledAction:id,due_at,context'])
            ->when($ruleId !== null, fn (Builder $runs): Builder => $runs->where('rule_id', $ruleId))
            ->when($result !== null, fn (Builder $runs): Builder => $runs->whereIn('outcome', self::RESULTS[$result] ?? []))
            ->orderByDesc('id')
            ->cursorPaginate(self::PER_PAGE)
            ->withQueryString();

        return $this->page($page, $this->references($user, $page->items()), fn (AutomationRun $run, ?array $record): array => [
            'id' => $run->id,
            'rule' => $run->rule->name,
            'step' => $this->words->action($run->action),
            'details' => $this->words->details($run->action, $run->scheduledAction->context['params'] ?? []),
            'record' => $record,
            'plannedAt' => $run->scheduledAction?->due_at->toIso8601String(),
            'ranAt' => $run->ran_at->toIso8601String(),
            'state' => match ($run->outcome) {
                RunOutcome::Succeeded => 'succeeded',
                RunOutcome::Failed => 'failed',
                default => 'skipped',
            },
            'explanation' => $this->words->explanation($run->outcome, $run->message),
        ]);
    }

    /**
     * What waits, the next one first.
     *
     * @return array{data: list<LogRow>, prev_page_url: string|null, next_page_url: string|null}
     */
    public function waiting(User $user, ?int $ruleId): array
    {
        $page = $this->unfinished()
            ->when($ruleId !== null, fn (Builder $steps): Builder => $steps->where('rule_id', $ruleId))
            ->cursorPaginate(self::PER_PAGE)
            ->withQueryString();

        return $this->page($page, $this->references($user, $page->items()), $this->waitingRow(...));
    }

    /**
     * The next steps that wait for a record or for what belongs to it, such
     * as the quotes of a deal.
     *
     * @return list<LogRow>
     */
    public function waitingFor(User $user, Model $record): array
    {
        $subjects = $this->recordSubjects->of($record);
        $steps = $this->unfinished()
            ->where(function (Builder $query) use ($subjects): void {
                foreach ($subjects as $type => $ids) {
                    $query->orWhere(fn (Builder $subject): Builder => $subject->where('subject_type', $type)->whereIn('subject_id', $ids));
                }
            })
            ->limit(self::PER_PAGE)
            ->get();
        $references = $this->references($user, $steps->all());

        return array_values($steps->map(fn (ScheduledAction $step): array => $this->waitingRow(
            $step,
            // The page is about the record, so it need not be named again.
            $step->subject_type === $record->getMorphClass() ? null : $references["{$step->subject_type}:{$step->subject_id}"] ?? null,
        ))->all());
    }

    /**
     * @return Builder<ScheduledAction>
     */
    private function unfinished(): Builder
    {
        return ScheduledAction::query()
            ->with('rule:id,name')
            ->whereIn('status', [ScheduledActionStatus::Pending, ScheduledActionStatus::Queued, ScheduledActionStatus::Running])
            ->orderBy('due_at')
            ->orderBy('id');
    }

    /**
     * @param  array{type: string, title: string|null, url: string|null}|null  $record
     * @return LogRow
     */
    private function waitingRow(ScheduledAction $step, ?array $record): array
    {
        return [
            'id' => $step->id,
            'rule' => $step->rule->name,
            'step' => $this->words->action($step->action),
            'details' => $this->words->details($step->action, $step->context['params'] ?? []),
            'record' => $record,
            'plannedAt' => $step->due_at->toIso8601String(),
            'ranAt' => null,
            'state' => match (true) {
                $step->status === ScheduledActionStatus::Running => 'running',
                $step->attempts > 0 => 'retrying',
                default => 'waiting',
            },
            'explanation' => null,
        ];
    }

    /**
     * @template TRow of AutomationRun|ScheduledAction
     *
     * @param  CursorPaginator<int, TRow>  $page
     * @param  array<string, array{type: string, title: string|null, url: string|null}>  $records
     * @param  callable(TRow, array{type: string, title: string|null, url: string|null}|null): LogRow  $row
     * @return array{data: list<LogRow>, prev_page_url: string|null, next_page_url: string|null}
     */
    private function page(CursorPaginator $page, array $records, callable $row): array
    {
        $data = [];

        foreach ($page->items() as $item) {
            $data[] = $row($item, $records["{$item->subject_type}:{$item->subject_id}"] ?? null);
        }

        return ['data' => $data, 'prev_page_url' => $page->previousPageUrl(), 'next_page_url' => $page->nextPageUrl()];
    }

    /**
     * The steps of a recurring trigger are about its schedule, which is no
     * record people know.
     *
     * @param  array<int, AutomationRun|ScheduledAction>  $rows
     * @return array<string, array{type: string, title: string|null, url: string|null}>
     */
    private function references(User $user, array $rows): array
    {
        $schedule = Relation::getMorphAlias(AutomationSchedule::class);
        $references = [];

        foreach ($rows as $row) {
            if ($row->subject_type !== null && $row->subject_id !== null && $row->subject_type !== $schedule) {
                $references[] = ['type' => $row->subject_type, 'id' => $row->subject_id];
            }
        }

        return $this->recordReferences->handle($user, $references);
    }
}
