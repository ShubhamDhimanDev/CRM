<?php

namespace App\Modules\Pipelines\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A lost deal was reopened into an open stage (DES-0007 "Domain events"),
 * dispatched after the transaction commits.
 */
final readonly class DealReopened implements DealEnteredStage
{
    use Dispatchable;

    public function __construct(
        public int $dealId,
        public int $stageId,
        public ?int $actorId,
    ) {}

    public function dealId(): int
    {
        return $this->dealId;
    }
}
