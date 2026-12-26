<?php

namespace App\Modules\Platform\Contracts;

use App\Modules\Platform\Data\RecordIds;

/**
 * Erases what a module keeps about records of other modules, such as planned
 * steps, alerts and timeline entries (DES-0013). Registered with
 * `RecordTraceErasers`; it knows the records by alias and id only, so a
 * module such as Automation takes part without knowing whose they are.
 */
interface RecordTraceEraser
{
    /**
     * Called in the transaction that erases the records.
     *
     * @return RecordIds What it deleted itself and may have audit entries
     */
    public function eraseTraces(RecordIds $records): RecordIds;
}
