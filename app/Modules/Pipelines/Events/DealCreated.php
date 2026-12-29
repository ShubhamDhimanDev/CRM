<?php

namespace App\Modules\Pipelines\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A deal was created (DES-0007 "Domain events"), dispatched after the
 * transaction commits. Carries the id, and whether
 * the deal is a row of an imported file.
 */
final readonly class DealCreated implements DealEnteredStage
{
    use Dispatchable;

    public function __construct(public int $dealId, public bool $isImported = false) {}

    public function dealId(): int
    {
        return $this->dealId;
    }
}
