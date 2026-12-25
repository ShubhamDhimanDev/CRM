<?php

namespace App\Modules\Pipelines\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A deal moved to another stage, of its pipeline or another one (DES-0007
 * "Domain events"), dispatched after the transaction commits.
 */
final readonly class DealStageChanged
{
    use Dispatchable;

    public function __construct(
        public int $dealId,
        public int $fromStageId,
        public int $toStageId,
    ) {}
}
