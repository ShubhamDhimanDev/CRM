<?php

namespace App\Modules\Pipelines\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A deal was won (DES-0007 "Domain events"), dispatched after the
 * transaction commits. Billing's invoice trigger and the alerts listen.
 */
final readonly class DealWon
{
    use Dispatchable;

    public function __construct(
        public int $dealId,
        public ?int $actorId,
    ) {}
}
