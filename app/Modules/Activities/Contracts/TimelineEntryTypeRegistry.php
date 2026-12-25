<?php

namespace App\Modules\Activities\Contracts;

use App\Modules\Activities\Data\TimelineEntryType;
use InvalidArgumentException;

/**
 * The kinds of timeline entry each module adds (DES-0007 "Timeline and
 * tasks"). Activities adds notes, calls and completed tasks; other modules
 * add theirs from their service providers.
 */
final class TimelineEntryTypeRegistry
{
    /** @var array<string, TimelineEntryType> */
    private array $types = [];

    public function register(TimelineEntryType ...$types): void
    {
        foreach ($types as $type) {
            if (isset($this->types[$type->key])) {
                throw new InvalidArgumentException("The timeline entry type [{$type->key}] is already registered.");
            }

            $this->types[$type->key] = $type;
        }
    }

    public function find(string $key): ?TimelineEntryType
    {
        return $this->types[$key] ?? null;
    }

    /**
     * @throws InvalidArgumentException when no module registered the type
     */
    public function get(string $key): TimelineEntryType
    {
        return $this->find($key) ?? throw new InvalidArgumentException("The timeline entry type [{$key}] is not registered.");
    }

    /**
     * @return list<TimelineEntryType>
     */
    public function all(): array
    {
        return array_values($this->types);
    }
}
