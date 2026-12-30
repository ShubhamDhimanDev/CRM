<?php

namespace App\Modules\Accounting\Data;

use App\Modules\Accounting\Enums\LinkType;
use App\Modules\Platform\Data\Money;

/**
 * How the payments, credit notes and refunds of an invoice are spread in the
 * books (DES-0035 A5). An accounting system takes no more on an invoice than
 * is due, and money is given back out of a credit note:
 *
 * - payments go first, up to the total of the invoice;
 * - credit notes pay what is still due, the oldest first;
 * - refunds come out of what is left of the credit notes.
 *
 * What does not fit has no place in the books yet: `overpaid` is money
 * received above the total, `uncredited` money given back without a credit
 * note.
 */
final readonly class InvoicePlan
{
    /**
     * @param  list<PlannedEntry>  $entries  In the order they are made
     */
    private function __construct(
        public array $entries,
        public Money $overpaid,
        public Money $uncredited,
    ) {}

    /**
     * @param  array<int, Money>  $payments  By id, in order
     * @param  array<int, Money>  $creditNotes  By id, in order
     * @param  array<int, Money>  $refunds  By id, in order
     */
    public static function of(Money $total, array $payments, array $creditNotes, array $refunds): self
    {
        $entries = [];
        $due = $total;
        $overpaid = Money::zero();
        $uncredited = Money::zero();
        $credit = [];

        foreach ($payments as $id => $amount) {
            $part = self::smaller($amount, $due);
            $due = $due->minus($part);
            $overpaid = $overpaid->plus($amount->minus($part));
            $entries[] = new PlannedEntry(LinkType::Payment, $id, 0, $part);
        }

        foreach ($creditNotes as $id => $amount) {
            $part = self::smaller($amount, $due);
            $due = $due->minus($part);
            $credit[$id] = $amount->minus($part);
            $entries[] = new PlannedEntry(LinkType::Allocation, $id, $id, $part);
        }

        foreach ($refunds as $id => $amount) {
            foreach ($credit as $creditNoteId => $left) {
                $part = self::smaller($amount, $left);
                $amount = $amount->minus($part);
                $credit[$creditNoteId] = $left->minus($part);
                $entries[] = new PlannedEntry(LinkType::Refund, $id, $creditNoteId, $part);
            }

            $uncredited = $uncredited->plus($amount);
        }

        return new self(
            array_values(array_filter($entries, fn (PlannedEntry $entry): bool => ! $entry->amount->isZero())),
            $overpaid,
            $uncredited,
        );
    }

    private static function smaller(Money $a, Money $b): Money
    {
        return $a->compare($b) > 0 ? $b : $a;
    }
}
