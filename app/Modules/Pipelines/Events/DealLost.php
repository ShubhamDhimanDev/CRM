<?php

namespace App\Modules\Pipelines\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A deal was lost (DES-0007 "Domain events"), dispatched after the
 * transaction commits. Quotes and Scheduling stop what is pending for it.
 */
final readonly class DealLost implements DealEnteredStage
{
    use Dispatchable;

    public function __construct(
        public int $dealId,
        public int $lostReasonId,
        public ?int $actorId,
    ) {}

    public function dealId(): int
    {
        return $this->dealId;
    }
}
