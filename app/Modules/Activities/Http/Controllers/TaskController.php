<?php

namespace App\Modules\Activities\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Activities\Actions\CancelTask;
use App\Modules\Activities\Actions\CompleteTask;
use App\Modules\Activities\Actions\CreateTask;
use App\Modules\Activities\Actions\DeleteTask;
use App\Modules\Activities\Actions\TaskRules;
use App\Modules\Activities\Actions\TaskSchedule;
use App\Modules\Activities\Actions\UpdateTask;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Activities\Data\Settings\TaskTypesSettings;
use App\Modules\Activities\Data\TaskData;
use App\Modules\Activities\Http\Requests\TaskRequest;
use App\Modules\Activities\Models\Task;
use App\Modules\Activities\Queries\MyTasks;
use App\Modules\Activities\Queries\RecordTasks;
use App\Modules\Activities\Queries\TaskList;
use App\Modules\Activities\Queries\TaskRows;
use App\Modules\Platform\Contracts\RecordVisibility;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Queries\ListQuery;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "My tasks", the open tasks of a deal or contact, and what people do with
 * tasks (DES-0007 "Timeline and tasks"). Linking a record needs view access
 * to it.
 */
class TaskController extends Controller
{
    public function __construct(
        private readonly RecordVisibility $visibility,
        private readonly TaskRules $rules,
        private readonly TaskSchedule $schedule,
    ) {}

    public function index(Request $request, MyTasks $myTasks): Response
    {
        $user = $this->actor($request);
        abort_unless($this->visibility->permits($user, Task::VIEW_PERMISSION), 403);

        return Inertia::render('tasks/index', [
            'groups' => $myTasks->groups($user),
            'can' => ['create' => $user->can(Task::CREATE_PERMISSION)],
        ]);
    }

    /**
     * Every task the user can see, as a list with filters and saved views.
     */
    public function all(Request $request, ListQuery $listQuery): Response
    {
        $user = $this->actor($request);

        return Inertia::render('tasks/list', [
            ...$listQuery->page($request, TaskList::KEY),
            'can' => ['create' => $user->can(Task::CREATE_PERMISSION)],
        ]);
    }

    /**
     * One task, for opening it from the list.
     */
    public function show(Request $request, Task $task, TaskRows $rows): JsonResponse
    {
        $user = $this->actor($request);
        Gate::authorize('view', $task);

        return response()->json(['task' => $rows->present($user, new Collection([$task]))[0]]);
    }

    /**
     * What a task form offers: the types, the active users, and the kinds of
     * record a task can be linked to.
     */
    public function options(Request $request, Settings $settings, TimelineTargetRegistry $targets): JsonResponse
    {
        $user = $this->actor($request);
        abort_unless($user->can(Task::CREATE_PERMISSION) || $this->visibility->permits($user, Task::UPDATE_PERMISSION), 403);

        $owners = [];

        foreach (User::query()->whereNull('deactivated_at')->orderBy('name')->orderBy('id')->get(['id', 'name']) as $owner) {
            $owners[] = ['id' => $owner->id, 'name' => $owner->name];
        }

        return response()->json([
            'types' => $settings->get(TaskTypesSettings::class)->options(),
            'recordTypes' => $targets->aliases(),
            'owners' => $owners,
        ]);
    }

    /**
     * The open tasks of a deal or contact.
     */
    public function forRecord(Request $request, string $target, int $id, TimelineTargetRegistry $targets, RecordTasks $recordTasks, Settings $settings): JsonResponse
    {
        $user = $this->actor($request);
        [, $record] = $targets->resolve($target, $id);
        Gate::authorize('view', $record);

        return response()->json([
            'tasks' => $recordTasks->open($user, $record),
            'types' => $settings->get(TaskTypesSettings::class)->options(),
            'can' => [
                'view' => $this->visibility->permits($user, Task::VIEW_PERMISSION),
                'create' => $user->can(Task::CREATE_PERMISSION),
            ],
        ]);
    }

    public function store(TaskRequest $request, CreateTask $createTask): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize(Task::CREATE_PERMISSION);

        $data = $request->toData($this->schedule);
        $this->ensureSeesRecord($user, $data);
        $task = $createTask->handle($user, $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':task added.', ['task' => $task->title])]);

        return back();
    }

    public function update(TaskRequest $request, Task $task, UpdateTask $updateTask): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('update', $task);

        $data = $request->toData($this->schedule);

        if ($this->rules->changesRecord($data, $task)) {
            $this->ensureSeesRecord($user, $data);
        }

        $task = $updateTask->handle($user, $task, $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':task saved.', ['task' => $task->title])]);

        return back();
    }

    public function complete(Request $request, Task $task, CompleteTask $completeTask): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('complete', $task);

        $task = $completeTask->handle($user, $task);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':task completed.', ['task' => $task->title])]);

        return back();
    }

    public function cancel(Task $task, CancelTask $cancelTask): RedirectResponse
    {
        Gate::authorize('update', $task);

        $task = $cancelTask->handle($task);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':task cancelled.', ['task' => $task->title])]);

        return back();
    }

    public function destroy(Task $task, DeleteTask $deleteTask): RedirectResponse
    {
        Gate::authorize('delete', $task);

        $deleteTask->handle($task);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':task deleted.', ['task' => $task->title])]);

        return back();
    }

    /**
     * A record the user cannot see gives the same error as a missing one.
     *
     * @throws ValidationException keyed `context_id`
     */
    private function ensureSeesRecord(User $user, TaskData $data): void
    {
        $record = $this->rules->record($data);

        if ($record !== null && $user->cannot('view', $record)) {
            throw TaskRules::recordNotFound();
        }
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
