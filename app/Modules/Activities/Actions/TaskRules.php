<?php

namespace App\Modules\Activities\Actions;

use App\Models\User;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Activities\Data\Settings\TaskTypesSettings;
use App\Modules\Activities\Data\TaskData;
use App\Modules\Activities\Enums\TaskStatus;
use App\Modules\Activities\Models\Task;
use App\Modules\Contacts\Actions\EnsureContactNotErased;
use App\Modules\Platform\Contracts\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The checks and derived values creating and editing a task share
 * (DES-0007 "Timeline and tasks").
 */
class TaskRules
{
    public const int TITLE_MAX = 255;

    public function __construct(
        private readonly Settings $settings,
        private readonly TaskSchedule $schedule,
        private readonly TimelineTargetRegistry $targets,
        private readonly EnsureContactNotErased $ensureNotErased,
    ) {}

    /**
     * The attributes to store. An edited task may keep a type that was
     * removed, an owner who was deactivated and a record that was deleted.
     * Its team is the linked record's, else the owner's primary team, worked
     * out again when the owner or the record changes.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException keyed `title`, `type`, `description`, `owner_id` or `context_id`
     */
    public function attributes(TaskData $data, ?Task $task = null): array
    {
        $title = Str::squish($data->title);
        $description = trim((string) $data->description);

        if ($title === '' || mb_strlen($title) > self::TITLE_MAX) {
            throw ValidationException::withMessages(['title' => __('Enter a title of at most :max characters.', ['max' => self::TITLE_MAX])]);
        }

        if (mb_strlen($description) > ManualEntryRules::BODY_MAX) {
            throw ValidationException::withMessages(['description' => __('Enter at most :max characters.', ['max' => ManualEntryRules::BODY_MAX])]);
        }

        if ($data->type !== $task?->type && ! $this->settings->get(TaskTypesSettings::class)->has($data->type)) {
            throw ValidationException::withMessages(['type' => __('Choose a task type from the list.')]);
        }

        $owner = $data->ownerId === null ? null : User::query()->find($data->ownerId);

        if ($owner === null || ($owner->deactivated_at !== null && $owner->id !== $task?->owner_id)) {
            throw ValidationException::withMessages(['owner_id' => __('Choose an active user.')]);
        }

        $attributes = [
            'title' => $title,
            'type' => $data->type,
            'description' => $description === '' ? null : $description,
            'due_at' => $data->dueAt === null || $data->dueHasTime ? $data->dueAt?->utc() : $this->schedule->endOfDay($data->dueAt),
            'due_has_time' => $data->dueAt !== null && $data->dueHasTime,
            'owner_id' => $owner->id,
        ];

        $changesRecord = $task === null || $this->changesRecord($data, $task);
        $record = $changesRecord ? $this->record($data) : $task->context;

        if ($changesRecord) {
            $attributes['context_type'] = $record?->getMorphClass();
            $attributes['context_id'] = $record?->getKey();
            $attributes['contact_id'] = $record === null ? null : $this->targets->forRecord($record)?->contactIdOf($record);
            $this->ensureNotErased->handle($attributes['contact_id'], 'context_id');
        }

        if ($changesRecord || $owner->id !== $task->owner_id) {
            $team = $record === null ? null : $this->targets->forRecord($record)?->teamIdOf($record);
            $attributes['team_id'] = $team ?? $owner->primary_team_id;
        }

        return $attributes;
    }

    public function changesRecord(TaskData $data, Task $task): bool
    {
        return $data->contextType !== $task->context_type || $data->contextId !== $task->context_id;
    }

    /**
     * The record to link: one with a timeline, such as a deal or a contact.
     *
     * @throws ValidationException keyed `context_id`
     */
    public function record(TaskData $data): ?Model
    {
        if ($data->contextType === null && $data->contextId === null) {
            return null;
        }

        try {
            return $this->targets->resolve((string) $data->contextType, (int) $data->contextId)[1];
        } catch (NotFoundHttpException) {
            throw self::recordNotFound();
        }
    }

    public static function recordNotFound(): ValidationException
    {
        return ValidationException::withMessages(['context_id' => __('Choose a record you can see.')]);
    }

    /**
     * @throws ValidationException keyed `task`
     */
    public function ensureOpen(Task $task): void
    {
        if ($task->status !== TaskStatus::Open) {
            throw ValidationException::withMessages(['task' => __('This task is already :status.', ['status' => Str::lower(__($task->status->label()))])]);
        }
    }
}
