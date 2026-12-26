<?php

namespace App\Modules\Platform\Data;

/**
 * A set of records of several kinds, as morph aliases and ids (DES-0013), so
 * that modules can hand over what they erased without the models.
 */
final class RecordIds
{
    /**
     * Ids in one `whereIn`, well below the limits of every database.
     */
    public const int CHUNK = 500;

    /**
     * @var array<string, array<int, true>>
     */
    private array $ids = [];

    /**
     * @param  iterable<int>  $ids
     */
    public function add(string $alias, iterable $ids): self
    {
        foreach ($ids as $id) {
            $this->ids[$alias][$id] = true;
        }

        return $this;
    }

    public function merge(self $records): self
    {
        foreach ($records->ids as $alias => $ids) {
            $this->add($alias, array_keys($ids));
        }

        return $this;
    }

    /**
     * Those that are not in the other set.
     */
    public function without(self $records): self
    {
        $rest = new self;

        foreach ($this->ids as $alias => $ids) {
            $rest->add($alias, array_keys(array_diff_key($ids, $records->ids[$alias] ?? [])));
        }

        return $rest;
    }

    /**
     * @return list<int>
     */
    public function of(string $alias): array
    {
        return array_keys($this->ids[$alias] ?? []);
    }

    public function isEmpty(): bool
    {
        return $this->ids === [];
    }

    /**
     * The records in portions for a query, each of one kind.
     *
     * @return iterable<array{string, non-empty-list<int>}>
     */
    public function chunks(): iterable
    {
        foreach ($this->ids as $alias => $ids) {
            foreach (array_chunk(array_keys($ids), self::CHUNK) as $chunk) {
                yield [$alias, $chunk];
            }
        }
    }
}
