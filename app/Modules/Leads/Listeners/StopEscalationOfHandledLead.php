<?php

namespace App\Modules\Leads\Listeners;

use App\Modules\Automation\Actions\CancelScheduledActions;
use App\Modules\Pipelines\Events\DealFirstContacted;
use App\Modules\Pipelines\Events\DealLost;
use App\Modules\Pipelines\Events\DealWon;
use App\Modules\Pipelines\Models\Deal;

/**
 * Cancels the waiting escalation once somebody contacted the customer or
 * closed the deal (DES-0007 "First response").
 */
class StopEscalationOfHandledLead
{
    private const string RULE = 'leads.response_escalation';

    public function __construct(private readonly CancelScheduledActions $cancelScheduledActions) {}

    public function handle(DealFirstContacted|DealWon|DealLost $event): void
    {
        $deal = Deal::query()->find($event->dealId);

        if ($deal !== null) {
            $this->cancelScheduledActions->handle($deal, self::RULE);
        }
    }
}
