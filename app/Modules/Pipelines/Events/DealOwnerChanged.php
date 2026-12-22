<?php

namespace App\Modules\Pipelines\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A deal changed owner or team (DES-0007 "Domain events"), dispatched after
 * the transaction commits. Carries ids only; a null owner is the unassigned
 * queue.
 */
final readonly class DealOwnerChanged
{
    use Dispatchable;

    public function __construct(
        public int $dealId,
        public ?int $fromOwnerId,
        public ?int $toOwnerId,
        public ?int $changedBy,
    ) {}
}
