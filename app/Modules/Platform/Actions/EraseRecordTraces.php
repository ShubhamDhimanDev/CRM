<?php

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Contracts\RecordTraceErasers;
use App\Modules\Platform\Data\RecordIds;

/**
 * Has every module erase what it keeps about the given records, and about
 * what was found on the way: a deleted timeline entry or task can have steps
 * and alerts too (DES-0013). Call it inside the transaction that erases them.
 */
class EraseRecordTraces
{
    public function __construct(private readonly RecordTraceErasers $erasers) {}

    /**
     * @return RecordIds The records found on the way
     */
    public function handle(RecordIds $records): RecordIds
    {
        $found = new RecordIds;
        $known = (new RecordIds)->merge($records);

        while (! $records->isEmpty()) {
            $next = new RecordIds;

            foreach ($this->erasers->all() as $eraser) {
                $next->merge($eraser->eraseTraces($records));
            }

            $records = $next->without($known);
            $known->merge($records);
            $found->merge($records);
        }

        return $found;
    }
}
