<?php

namespace App\Modules\Automation\Contracts;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * Which other records belong to a record, so its page can show what is
 * planned for them too: the quotes, invoices and jobs of a deal. Bound as a
 * singleton by Automation; the module that owns the other records registers
 * them from its provider's `boot()` with `callAfterResolving`.
 */
final class RecordSubjects
{
    /**
     * @var array<string, array<string, Closure(Model): list<int>>>
     */
    private array $subjects = [];

    /**
     * @param  string  $recordAlias  The morph alias of the record with the page, for example `pipelines.deal`
     * @param  string  $subjectAlias  The morph alias of the records that belong to it
     * @param  Closure(Model): list<int>  $ids  Their ids
     */
    public function register(string $recordAlias, string $subjectAlias, Closure $ids): void
    {
        $this->subjects[$recordAlias][$subjectAlias] = $ids;
    }

    /**
     * The record itself and what belongs to it: ids by morph alias.
     *
     * @return array<string, list<int>>
     */
    public function of(Model $record): array
    {
        $alias = $record->getMorphClass();
        $ids = [$alias => [(int) $record->getKey()]];

        foreach ($this->subjects[$alias] ?? [] as $subjectAlias => $read) {
            $found = $read($record);

            if ($found !== []) {
                $ids[$subjectAlias] = $found;
            }
        }

        return $ids;
    }
}
