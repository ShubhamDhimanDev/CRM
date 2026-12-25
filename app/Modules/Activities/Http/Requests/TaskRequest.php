<?php

namespace App\Modules\Activities\Http\Requests;

use App\Modules\Activities\Actions\ManualEntryRules;
use App\Modules\Activities\Actions\TaskRules;
use App\Modules\Activities\Actions\TaskSchedule;
use App\Modules\Activities\Data\Settings\TaskTypesSettings;
use App\Modules\Activities\Data\TaskData;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The task form's shape. The due date and time are in the install timezone;
 * without a time the task is due at the end of the day. `Actions\TaskRules`
 * checks the rest; the controller authorises.
 */
class TaskRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:'.TaskRules::TITLE_MAX],
            'type' => ['required', 'string', 'max:'.TaskTypesSettings::KEY_MAX],
            'description' => ['nullable', 'string', 'max:'.ManualEntryRules::BODY_MAX],
            'due_date' => ['nullable', 'required_with:due_time', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'due_time' => ['nullable', 'date_format:H:i'],
            'owner_id' => ['required', 'integer', 'min:1'],
            'context_type' => ['nullable', 'required_with:context_id', 'string', 'max:100'],
            'context_id' => ['nullable', 'required_with:context_type', 'integer', 'min:1'],
        ];
    }

    public function toData(TaskSchedule $schedule): TaskData
    {
        $time = $this->text('due_time');

        return new TaskData(
            title: $this->string('title')->toString(),
            type: $this->string('type')->toString(),
            ownerId: $this->integer('owner_id'),
            description: $this->text('description'),
            dueAt: $schedule->fromForm($this->text('due_date'), $time),
            dueHasTime: $time !== null,
            contextType: $this->text('context_type'),
            contextId: $this->filled('context_id') ? $this->integer('context_id') : null,
        );
    }

    private function text(string $key): ?string
    {
        return $this->filled($key) ? $this->string($key)->toString() : null;
    }
}
