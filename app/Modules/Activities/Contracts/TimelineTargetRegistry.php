<?php

namespace App\Modules\Activities\Contracts;

use App\Modules\Activities\Data\TimelineTarget;
use Closure;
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

    /** @var array<string, Closure(Model): ?Model> */
    private array $parts = [];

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
     * Registers a record without a timeline whose work belongs to one that
     * has: a quote's tasks are the deal's.
     *
     * @param  string  $alias  Its morph alias, such as `quotes.quote`
     * @param  Closure(Model): ?Model  $record  The record with the timeline
     */
    public function registerPart(string $alias, Closure $record): void
    {
        $this->parts[$alias] = $record;
    }

    /**
     * The record with a timeline that the given one is, or is a part of.
     */
    public function recordOf(Model $subject): ?Model
    {
        if ($this->forRecord($subject) !== null) {
            return $subject;
        }

        $record = ($this->parts[$subject->getMorphClass()] ?? null)?->__invoke($subject);

        return $record instanceof Model && $this->forRecord($record) !== null ? $record : null;
    }

    /**
     * What is still worked on for these contacts, such as their open deals.
     *
     * @param  list<int>  $contactIds
     * @return list<Model>
     */
    public function openRecordsOf(array $contactIds): array
    {
        $records = [];

        foreach ($contactIds === [] ? [] : $this->targets as $target) {
            if ($target->openOf !== null) {
                array_push($records, ...($target->openOf)($contactIds));
            }
        }

        return $records;
    }

    /**
     * The morph aliases of the records somebody has, and of their parts.
     *
     * @return list<string>
     */
    public function ownedAliases(): array
    {
        $owned = array_filter($this->targets, fn (TimelineTarget $target): bool => $target->ownerId !== null);

        return [...array_keys($owned), ...array_keys($this->parts)];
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
