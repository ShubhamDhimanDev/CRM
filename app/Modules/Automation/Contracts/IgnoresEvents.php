<?php

namespace App\Modules\Automation\Contracts;

/**
 * A trigger that can tell from the event alone that no rule has to look at
 * it, so that nothing is queued. For events that come by the thousand, such as
 * the rows of an import. `Trigger::subject()` still refuses them, for events
 * queued before a deploy.
 */
interface IgnoresEvents
{
    /**
     * Whether the event never fires the trigger. Called in the producer's
     * process, so it runs no query.
     */
    public function ignores(object $event): bool;
}
