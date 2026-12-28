<?php

namespace App\Modules\Billing\Queries;

use App\Modules\Billing\Enums\CreditNoteStatus;
use App\Modules\Billing\Models\CreditNoteLine;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Platform\Data\Money;
use Illuminate\Database\Eloquent\Builder;

/**
 * What was credited on an invoice so far, from the credit notes that count
 * (DES-0023). Added up in PHP, because a sum in SQL is not exact on every
 * database. Ask for it while the invoice is locked when something depends on
 * it.
 */
class CreditedLines
{
    /**
     * @return array<int, array{tax: Money, total: Money}> By the id of the invoice line; a line without credit is missing
     */
    public function of(Invoice $invoice): array
    {
        $credited = [];
        $lines = CreditNoteLine::query()
            ->whereHas('creditNote', fn (Builder $notes): Builder => $notes
                ->where('invoice_id', $invoice->id)
                ->where('status', CreditNoteStatus::Issued))
            ->get(['id', 'invoice_line_id', 'tax', 'total']);

        foreach ($lines as $line) {
            $before = $credited[$line->invoice_line_id] ?? ['tax' => Money::zero(), 'total' => Money::zero()];
            $credited[$line->invoice_line_id] = ['tax' => $before['tax']->plus($line->tax), 'total' => $before['total']->plus($line->total)];
        }

        return $credited;
    }

    /**
     * The sum over all lines, with tax.
     */
    public function totalOf(Invoice $invoice): Money
    {
        return array_reduce($this->of($invoice), fn (Money $sum, array $line): Money => $sum->plus($line['total']), Money::zero());
    }
}
