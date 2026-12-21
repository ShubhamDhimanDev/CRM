<?php

namespace App\Modules\Automation\Data;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * The subject of a trigger evaluation that does not come from an event:
 * a recurring trigger's `automation_schedules` row, or a subject whose
 * anchored steps are re-planned (`Actions\ReplanScheduledActions`).
 * Carries the morph alias and id only, so the queued job stays small.
 */
final readonly class TriggerSubject
{
    public function __construct(
        public string $subjectType,
        public int $subjectId,
    ) {}

    public static function of(Model $subject): self
    {
        $key = $subject->getKey();

        return new self($subject->getMorphClass(), is_numeric($key) ? (int) $key : 0);
    }

    /**
     * The record, or null when it no longer exists or its alias is unknown.
     */
    public function resolve(): ?Model
    {
        $class = Relation::getMorphedModel($this->subjectType);

        if ($class === null || ! is_subclass_of($class, Model::class)) {
            return null;
        }

        return $class::query()->find($this->subjectId);
    }
}
