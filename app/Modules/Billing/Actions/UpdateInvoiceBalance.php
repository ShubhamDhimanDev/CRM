<?php

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Platform\Data\Money;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use LogicException;

/**
 * Sets what is paid and still due on an invoice, and the status that follows
 * (DES-0011 "State machine"). It counts from all recorded payments, never
 * from the last one, so it cannot drift. Call it with the locked invoice,
 * inside the transaction that changes its payments, credit notes or refunds.
 *
 * A refund counts only as far as the customer paid more than is owed; the
 * rest of it was given back without a credit note, which does not make the
 * customer owe it again (V7, DES-0023 "Balance"). A negative balance is what
 * the customer still has to get back.
 */
class UpdateInvoiceBalance
{
    /**
     * @param  Money  $received  The sum of every payment that counts
     * @param  DateTimeInterface|null  $paidAt  When the money came that may settle it
     */
    public function handle(Invoice $invoice, Money $received, ?DateTimeInterface $paidAt = null): void
    {
        if (in_array($invoice->status, [InvoiceStatus::Draft, InvoiceStatus::Discarded], true)) {
            throw new LogicException("Invoice [{$invoice->id}] is not issued and cannot have payments.");
        }

        $invoice->amount_paid = $received;
        $balance = $invoice->balance();
        $invoice->balance_due = $balance;

        if ($invoice->status !== InvoiceStatus::Void) {
            $isCredited = ! $invoice->credited_total->isZero() && $invoice->amountOwed()->isZero();
            $isPaid = ! $isCredited && ! $received->isZero() && ($balance->isZero() || $balance->isNegative());

            $invoice->fill([
                'status' => match (true) {
                    $isCredited => InvoiceStatus::Credited,
                    $isPaid => InvoiceStatus::Paid,
                    ! $received->isZero() => InvoiceStatus::PartiallyPaid,
                    $invoice->sent_at !== null => InvoiceStatus::Sent,
                    default => InvoiceStatus::Issued,
                },
                'paid_at' => match (true) {
                    $isPaid => $invoice->paid_at ?? CarbonImmutable::instance($paidAt ?? now())->utc(),
                    $isCredited => $invoice->paid_at,
                    default => null,
                },
            ]);
        }

        $invoice->save();
    }
}
