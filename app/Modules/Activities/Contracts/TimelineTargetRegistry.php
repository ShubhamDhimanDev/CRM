<?php

namespace App\Modules\Activities\Contracts;

use App\Modules\Activities\Data\TimelineTarget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The records that have a timeline (K7): Activities registers contacts and
 * Pipelines registers deals, so Activities never needs to know Pipelines.
 */
final class TimelineTargetRegistry
{
    /** @var array<string, TimelineTarget> */
    private array $targets = [];

    public function register(TimelineTarget ...$targets): void
    {
        foreach ($targets as $target) {
            if (Relation::getMorphedModel($target->alias) === null) {
                throw new InvalidArgumentException("The timeline target [{$target->alias}] is not a morph alias.");
            }

            $this->targets[$target->alias] = $target;
        }
    }

    /**
     * The morph aliases of every record with a timeline.
     *
     * @return list<string>
     */
    public function aliases(): array
    {
        return array_keys($this->targets);
    }

    public function find(string $alias): ?TimelineTarget
    {
        return $this->targets[$alias] ?? null;
    }

    public function forRecord(Model $record): ?TimelineTarget
    {
        return $this->find($record->getMorphClass());
    }

    /**
     * The record behind a route's target alias and id.
     *
     * @return array{TimelineTarget, Model}
     *
     * @throws NotFoundHttpException for an unknown alias or a missing record
     */
    public function resolve(string $alias, int $id): array
    {
        $target = $this->find($alias);
        $class = $target ? Relation::getMorphedModel($alias) : null;

        if ($target === null || $class === null || ! is_subclass_of($class, Model::class)) {
            throw new NotFoundHttpException;
        }

        $record = $class::query()->find($id);

        if (! $record instanceof Model) {
            throw new NotFoundHttpException;
        }

        return [$target, $record];
    }
}
