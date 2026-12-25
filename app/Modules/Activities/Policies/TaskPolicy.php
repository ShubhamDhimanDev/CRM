<?php

namespace App\Modules\Activities\Policies;

use App\Models\User;
use App\Modules\Activities\Models\Task;
use App\Modules\Platform\Contracts\RecordVisibility;

/**
 * Record checks for tasks (ADR-0009, DES-0007 "Authorization & tenancy"):
 * each scoped permission at the user's scope, where `own` covers the tasks
 * a user has to do and the ones they created. Whoever has to do a task may
 * also complete it without the edit permission, as a field technician.
 */
class TaskPolicy
{
    public function __construct(private readonly RecordVisibility $visibility) {}

    public function view(User $user, Task $task): bool
    {
        return $this->visibility->allows($user, Task::VIEW_PERMISSION, $task);
    }

    public function update(User $user, Task $task): bool
    {
        return $this->visibility->allows($user, Task::UPDATE_PERMISSION, $task);
    }

    public function complete(User $user, Task $task): bool
    {
        return $this->update($user, $task) || ($task->owner_id === $user->id && $this->view($user, $task));
    }

    public function delete(User $user, Task $task): bool
    {
        return $this->visibility->allows($user, Task::DELETE_PERMISSION, $task);
    }
}
