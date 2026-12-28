<?php

namespace App\Modules\Payments\Actions;

use App\Models\User;
use App\Modules\Billing\Actions\RecordInvoiceRefunds;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Payments\Queries\MadeRefunds;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A refund made in the CRM did not happen after all (DES-0023): the gateway
 * refused it, or a person noted it by mistake. It stays in the list and no
 * longer counts, so the customer still has to get the money.
 */
class FailRefund
{
    public function __construct(
        private readonly MadeRefunds $madeRefunds,
        private readonly RecordInvoiceRefunds $recordInvoiceRefunds,
        private readonly PaymentTimeline $timeline,
        private readonly AlertAccountsOfRefund $alertAccountsOfRefund,
    ) {}

    /**
     * @param  bool  $tellAccounts  When nobody is looking at it now; it also has to be confirmed then
     */
    public function handle(PaymentRefund $refund, string $reason, ?User $actor = null, bool $tellAccounts = false): PaymentRefund
    {
        $refund = DB::transaction(function () use ($refund, $reason, $actor, $tellAccounts): PaymentRefund {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($refund->payment->invoice_id);
            $refund = PaymentRefund::query()->lockForUpdate()->findOrFail($refund->id);

            // Meanwhile the webhook can have said how it ended.
            if ($refund->failed_at !== null || $refund->external_id !== null) {
                return $refund;
            }

            $refund->update([
                'failed_at' => now(),
                'failure_reason' => Str::limit($reason, 252),
                ...($tellAccounts ? ['acknowledged_by' => null, 'acknowledged_at' => null] : []),
            ]);
            $this->recordInvoiceRefunds->handle($invoice, $this->madeRefunds->on($invoice));
            $this->timeline->refunded($invoice, $refund, $actor);

            return $refund;
        }, attempts: 3);

        if ($tellAccounts && $refund->failed_at !== null) {
            $this->alertAccountsOfRefund->handle($refund);
        }

        return $refund;
    }
}
