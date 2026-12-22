<?php

namespace App\Modules\Pipelines\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A deal was deleted (DES-0007 "Domain events"), dispatched after the
 * transaction commits. Carries the id only.
 */
final readonly class DealDeleted
{
    use Dispatchable;

    public function __construct(public int $dealId) {}
}
