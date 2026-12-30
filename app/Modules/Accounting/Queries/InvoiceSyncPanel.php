<?php

namespace App\Modules\Accounting\Queries;

use App\Models\User;
use App\Modules\Accounting\Actions\AlertSyncProblems;
use App\Modules\Accounting\Enums\LinkType;
use App\Modules\Accounting\Models\AccountingInvoice;
use App\Modules\Accounting\Models\AccountingLink;
use App\Modules\Billing\Models\Invoice;

/**
 * Where an invoice is in the books, for the panel on its page. It asks
 * nobody outside the CRM.
 */
class InvoiceSyncPanel
{
    public function __construct(private readonly AccountingState $state) {}

    /**
     * @return array<string, mixed>|null Null while the sync is off and for an invoice it has not looked at
     */
    public function props(Invoice $invoice, User $user): ?array
    {
        $system = $this->state->activeSystem();
        $organisation = $system?->organisation();

        if ($system === null || $organisation === null) {
            return null;
        }

        $of = ['system' => $system->key(), 'organisation_id' => $organisation->id];
        $state = AccountingInvoice::query()->where($of)->where('invoice_id', $invoice->id)->first();

        if ($state === null) {
            return null;
        }

        $externalId = AccountingLink::query()->where($of)->where('type', LinkType::Invoice)->where('record_id', $invoice->id)->value('external_id');

        return [
            'system' => $system->label(),
            'status' => $state->status->value,
            'statusLabel' => __($state->status->label()),
            'message' => $state->message,
            'syncedAt' => $state->synced_at?->toIso8601String(),
            'url' => is_string($externalId) ? $system->invoiceUrl($externalId) : null,
            'canRetry' => $state->status->isProblem() && $user->can(AlertSyncProblems::PERMISSION),
        ];
    }
}
