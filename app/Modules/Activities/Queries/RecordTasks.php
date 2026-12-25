<?php

namespace App\Modules\Activities\Queries;

use App\Models\User;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Activities\Enums\TaskStatus;
use App\Modules\Activities\Models\Task;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The open tasks of a deal or contact that the user can see, soonest first
 * and those without a due date last. A contact's include the tasks of its
 * deals, as its timeline does (DES-0007 K7). The caller checks that the
 * user may view the record.
 *
 * @phpstan-import-type TaskRow from TaskRows
 */
class RecordTasks
{
    public const int LIMIT = 100;

    public function __construct(
        private readonly TimelineTargetRegistry $targets,
        private readonly TaskRows $rows,
    ) {}

    /**
     * @return list<TaskRow>
     *
     * @throws InvalidArgumentException for a record tasks cannot be linked to
     */
    public function open(User $user, Model $record): array
    {
        $target = $this->targets->forRecord($record)
            ?? throw new InvalidArgumentException('The record ['.$record->getMorphClass().'] has no tasks.');

        $query = Task::query()->visibleTo($user, Task::VIEW_PERMISSION)->where('status', TaskStatus::Open);

        if ($target->listsByContact) {
            $query->where('contact_id', $record->getKey());
        } else {
            $query->where('context_type', $record->getMorphClass())->where('context_id', $record->getKey());
        }

        return $this->rows->present($user, $query
            ->orderByRaw('case when due_at is null then 1 else 0 end')
            ->orderBy('due_at')
            ->orderBy('id')
            ->limit(self::LIMIT)
            ->get());
    }
}
