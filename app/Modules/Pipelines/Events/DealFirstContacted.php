<?php

namespace App\Modules\Pipelines\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Someone contacted the customer of a deal for the first time (DES-0007
 * "First response"), so Leads can cancel its escalation. Dispatched once
 * per deal.
 */
final readonly class DealFirstContacted
{
    use Dispatchable;

    public function __construct(public int $dealId) {}
}
