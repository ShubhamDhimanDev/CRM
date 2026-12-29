<?php

namespace App\Modules\Pipelines\Events;

/**
 * What every event has that puts a deal in a stage: created, moved, won, lost
 * or reopened (DES-0025). One change dispatches exactly one of them.
 */
interface DealEnteredStage
{
    public function dealId(): int;
}
