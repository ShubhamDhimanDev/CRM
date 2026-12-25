<?php

namespace App\Modules\Billing\Listeners;

use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Pipelines\Events\DealOwnerChanged;
use App\Modules\Pipelines\Models\Deal;

/**
 * Gives a deal's invoices to its new owner and team while they are neither
 * paid nor void (DES-0011 "Listeners"). The deal's own audit entry tells of
 * the change. Runs also while Billing is switched off, so nothing is out of
 * step later.
 */
class MoveInvoicesToDealOwner
{
    public function handle(DealOwnerChanged $event): void
    {
        $deal = Deal::query()->withTrashed()->find($event->dealId, ['id', 'owner_id', 'team_id']);

        if ($deal === null) {
            return;
        }

        Invoice::query()
            ->where('deal_id', $deal->id)
            ->whereNotIn('status', [InvoiceStatus::Paid, InvoiceStatus::Void])
            ->toBase()
            ->update(['owner_id' => $deal->owner_id, 'team_id' => $deal->team_id]);
    }
}
