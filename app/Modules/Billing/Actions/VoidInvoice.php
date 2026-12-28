<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Automation\Actions\CancelScheduledActions;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Events\InvoiceVoided;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Platform\Actions\RevokePublicLinks;
use App\Modules\Platform\Data\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Cancels an issued invoice nobody paid anything on (DES-0011 V6) and that
 * has no credit note; those are credited instead (DES-0023). It keeps
 * its number, the customer's link stops working and no reminder goes out any
 * more. The caller authorises `void` on the invoice.
 */
class VoidInvoice
{
    public const int REASON_MAX = 255;

    /**
     * An invoice without payments is voided from any of these.
     */
    public const array VOIDABLE = [InvoiceStatus::Issued, InvoiceStatus::Sent];

    public function __construct(
        private readonly RevokePublicLinks $revokePublicLinks,
        private readonly CancelScheduledActions $cancelScheduledActions,
        private readonly InvoiceTimeline $timeline,
    ) {}

    /**
     * @throws ValidationException keyed `invoice` or `reason`
     */
    public function handle(?User $actor, Invoice $invoice, string $reason): Invoice
    {
        $reason = trim($reason);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:'.self::REASON_MAX]])->validate();

        return DB::transaction(function () use ($actor, $invoice, $reason): Invoice {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            $refusal = match (true) {
                ! $invoice->amount_paid->isZero() => __('This invoice has a payment and cannot be voided.'),
                ! $invoice->credited_total->isZero() => __('This invoice has a credit note and cannot be voided. Credit the rest instead.'),
                ! in_array($invoice->status, self::VOIDABLE, true) => __('Only an issued invoice without payments can be voided.'),
                default => null,
            };

            if ($refusal !== null) {
                throw ValidationException::withMessages(['invoice' => $refusal]);
            }

            $invoice->fill([
                'status' => InvoiceStatus::Void,
                'voided_at' => now(),
                'voided_by' => $actor?->id,
                'void_reason' => $reason,
                'balance_due' => Money::zero(),
            ])->save();

            $this->revokePublicLinks->handle($invoice);
            $this->cancelScheduledActions->handle($invoice);
            $this->timeline->voided($invoice, $actor);

            DB::afterCommit(fn () => InvoiceVoided::dispatch($invoice->id, $actor?->id));

            return $invoice;
        });
    }
}
