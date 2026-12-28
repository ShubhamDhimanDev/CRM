<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Automation\Actions\CancelScheduledActions;
use App\Modules\Billing\Data\CreditNoteContent;
use App\Modules\Billing\Enums\CreditNoteStatus;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Events\InvoiceCredited;
use App\Modules\Billing\Models\CreditNote;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Queries\CreditedLines;
use App\Modules\Billing\Queries\InvoiceCopies;
use App\Modules\Billing\Queries\InvoiceStates;
use App\Modules\Platform\Actions\NextNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Credits an issued invoice in whole or in part (DES-0023, #50): a numbered
 * credit note with the tax that is taken back, which lowers what the customer
 * owes. It gives no money back; Payments does that once the customer has
 * something to get. The caller authorises `create` for the invoice.
 *
 * The number is taken last and given back when anything fails, so numbers
 * have no gaps. The PDF is made after that; when it fails, `StoreCreditNotePdf`
 * makes it the next time someone needs it.
 */
class IssueCreditNote
{
    public const int REASON_MAX = 500;

    /**
     * An invoice is credited from any of these.
     */
    public const array CREDITABLE = [...InvoiceStates::UNPAID, InvoiceStatus::Paid];

    public function __construct(
        private readonly PriceCreditNote $priceCreditNote,
        private readonly CreditedLines $creditedLines,
        private readonly InvoiceCopies $copies,
        private readonly NextNumber $nextNumber,
        private readonly UpdateInvoiceBalance $updateInvoiceBalance,
        private readonly CancelScheduledActions $cancelScheduledActions,
        private readonly StoreCreditNotePdf $storeCreditNotePdf,
        private readonly InvoiceStates $states,
        private readonly InvoiceTimeline $timeline,
    ) {}

    /**
     * @throws ValidationException keyed `invoice`, `reason`, `amounts` or `amounts.<line id>`
     */
    public function handle(?User $actor, Invoice $invoice, CreditNoteContent $content): CreditNote
    {
        $reason = trim($content->reason);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:'.self::REASON_MAX]])->validate();

        $creditNote = DB::transaction(function () use ($actor, $invoice, $content, $reason): CreditNote {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $this->ensureCreditable($invoice);
            $priced = $this->priceCreditNote->handle($invoice, $content->amounts);

            if ($priced->total->isZero()) {
                throw ValidationException::withMessages(['amounts' => __('Enter an amount on at least one line.')]);
            }

            $creditNote = CreditNote::query()->create([
                ...$this->copies->forCreditNote($invoice),
                'invoice_id' => $invoice->id,
                'contact_id' => $invoice->contact_id,
                'owner_id' => $invoice->owner_id,
                'team_id' => $invoice->team_id,
                'status' => CreditNoteStatus::Issued,
                'currency' => $invoice->currency,
                'reason' => $reason,
                'net_total' => $priced->net,
                'tax_total' => $priced->tax,
                'total' => $priced->total,
                'issued_by' => $actor?->id,
                'number' => $this->nextNumber->handle(CreditNote::NUMBER_SEQUENCE),
            ]);

            foreach ($priced->lines as $position => ['line' => $line, 'net' => $net, 'tax' => $tax, 'total' => $total]) {
                $creditNote->lines()->create([
                    'invoice_line_id' => $line->id,
                    'position' => $position,
                    'sku' => $line->sku,
                    'description' => $line->description,
                    'tax_rate_key' => $line->tax_rate_key,
                    'tax_name' => $line->tax_name,
                    'tax_percent' => $line->tax_percent,
                    'net' => $net,
                    'tax' => $tax,
                    'total' => $total,
                ]);
            }

            $invoice->credited_total = $this->creditedLines->totalOf($invoice);
            $this->updateInvoiceBalance->handle($invoice, $invoice->amount_paid);

            if (! $this->states->isUnpaid($invoice)) {
                $this->cancelScheduledActions->handle($invoice);
            }

            $this->timeline->credited($invoice, $creditNote, $actor);

            DB::afterCommit(fn () => InvoiceCredited::dispatch($invoice->id, $creditNote->id, $actor?->id));

            return $creditNote;
        }, attempts: 3);

        try {
            $this->storeCreditNotePdf->handle($creditNote);
        } catch (Throwable $exception) {
            report($exception);
        }

        return $creditNote;
    }

    /**
     * @throws ValidationException
     */
    private function ensureCreditable(Invoice $invoice): void
    {
        if (! in_array($invoice->status, self::CREDITABLE, true)) {
            throw ValidationException::withMessages(['invoice' => match ($invoice->status) {
                InvoiceStatus::Draft => __('This invoice is still a draft. Change or discard it instead.'),
                InvoiceStatus::Credited => __('This invoice is already credited in full.'),
                default => __('A cancelled invoice cannot be credited.'),
            }]);
        }
    }
}
