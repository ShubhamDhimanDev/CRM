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
 * inside the transaction that changes its payments.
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

        // Nothing is owed on a void invoice, so money that still came is to be given back (V13).
        $isVoid = $invoice->status === InvoiceStatus::Void;
        $balance = ($isVoid ? Money::zero() : $invoice->total)->minus($received);
        $invoice->fill(['amount_paid' => $received, 'balance_due' => $balance]);

        if (! $isVoid) {
            $isPaid = ! $received->isZero() && ($balance->isZero() || $balance->isNegative());

            $invoice->fill([
                'status' => match (true) {
                    $isPaid => InvoiceStatus::Paid,
                    ! $received->isZero() => InvoiceStatus::PartiallyPaid,
                    $invoice->sent_at !== null => InvoiceStatus::Sent,
                    default => InvoiceStatus::Issued,
                },
                'paid_at' => $isPaid ? ($invoice->paid_at ?? CarbonImmutable::instance($paidAt ?? now())->utc()) : null,
            ]);
        }

        $invoice->save();
    }
}
