<?php

namespace App\Modules\Billing\Queries;

use App\Modules\Billing\Enums\InvoiceState;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The status people see of an invoice (DES-0011 "Displayed status"), for one
 * invoice and as a condition of a query. Keep the two alike.
 */
class InvoiceStates
{
    /**
     * An invoice with one of these waits for money and can be overdue.
     */
    public const array UNPAID = [InvoiceStatus::Issued, InvoiceStatus::Sent, InvoiceStatus::PartiallyPaid];

    /**
     * Whether the customer still owes money on it, in time or not.
     */
    public function isUnpaid(Invoice $invoice): bool
    {
        return in_array($invoice->status, self::UNPAID, true)
            && ! $invoice->balance_due->isZero()
            && ! $invoice->balance_due->isNegative();
    }

    public function of(Invoice $invoice): InvoiceState
    {
        return match (true) {
            $this->isOverdue($invoice) => InvoiceState::Overdue,
            $invoice->status === InvoiceStatus::Sent && $invoice->viewed_at !== null => InvoiceState::Viewed,
            default => InvoiceState::from($invoice->status->value),
        };
    }

    /**
     * The words for it. An overdue invoice also says when a part is paid, a
     * void one when money arrived after all (V13), and a settled one when the
     * customer has to get money back (DES-0023).
     */
    public function label(Invoice $invoice): string
    {
        $state = $this->of($invoice);

        return match (true) {
            $state === InvoiceState::Overdue && $invoice->status === InvoiceStatus::PartiallyPaid => __('Overdue - partly paid'),
            $state === InvoiceState::Void && $invoice->balance_due->isNegative() => __('Void - payment received'),
            $state === InvoiceState::Credited && $invoice->balance_due->isNegative() => __('Credited - refund due'),
            $state === InvoiceState::Paid && $invoice->balance_due->isNegative() => __('Paid - refund due'),
            default => __($state->label()),
        };
    }

    /**
     * Limits a query of invoices to those in any of the states.
     *
     * @param  Builder<Model>  $query
     * @param  non-empty-list<InvoiceState>  $states
     * @return Builder<Model>
     */
    public function constrain(Builder $query, array $states): Builder
    {
        return $query->where(function (Builder $invoices) use ($states): void {
            foreach ($states as $state) {
                $invoices->orWhere(fn (Builder $query): Builder => match ($state) {
                    InvoiceState::Overdue => $query
                        ->whereIn($query->qualifyColumn('status'), self::UNPAID)
                        ->whereNotNull($query->qualifyColumn('overdue_at'))
                        ->where($query->qualifyColumn('balance_due'), '>', 0),
                    InvoiceState::PartiallyPaid => $this->notOverdue($query, InvoiceStatus::PartiallyPaid),
                    InvoiceState::Viewed => $this->notOverdue($query, InvoiceStatus::Sent)->whereNotNull($query->qualifyColumn('viewed_at')),
                    InvoiceState::Sent => $this->notOverdue($query, InvoiceStatus::Sent)->whereNull($query->qualifyColumn('viewed_at')),
                    InvoiceState::Issued => $this->notOverdue($query, InvoiceStatus::Issued),
                    default => $query->where($query->qualifyColumn('status'), InvoiceStatus::from($state->value)),
                });
            }
        });
    }

    private function isOverdue(Invoice $invoice): bool
    {
        return $invoice->overdue_at !== null && $this->isUnpaid($invoice);
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    private function notOverdue(Builder $query, InvoiceStatus $status): Builder
    {
        return $query
            ->where($query->qualifyColumn('status'), $status)
            ->where(fn (Builder $due): Builder => $due
                ->whereNull($due->qualifyColumn('overdue_at'))
                ->orWhere($due->qualifyColumn('balance_due'), '<=', 0));
    }
}
