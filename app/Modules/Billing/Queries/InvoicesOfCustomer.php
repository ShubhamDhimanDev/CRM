<?php

namespace App\Modules\Billing\Queries;

use App\Modules\Billing\Enums\InvoiceState;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalogue\Queries\DocumentFormatter;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Data\CursorPage;
use Illuminate\Database\Eloquent\Builder;

/**
 * The invoices a customer sees in the portal (DES-0031): those their link
 * opens, so no drafts and no void ones. Name every key here, so that nothing
 * internal slips in.
 *
 * @phpstan-type CustomerInvoiceRow array{id: int, number: string|null, title: string|null, date: string|null, dueDate: string|null, total: string, balanceDue: string|null, state: string}
 */
class InvoicesOfCustomer
{
    private const int PER_PAGE = 20;

    private const int UNPAID_MAX = 10;

    public function __construct(
        private readonly InvoiceStates $states,
        private readonly DocumentFormatter $formatter,
        private readonly MoneyFormatter $money,
    ) {}

    /**
     * Those to pay, the first due first.
     *
     * @param  non-empty-list<int>  $contactIds
     * @return list<CustomerInvoiceRow>
     */
    public function unpaid(array $contactIds): array
    {
        $invoices = $this->visible($contactIds)
            ->whereIn('status', InvoiceStates::UNPAID)
            ->where('balance_due', '>', 0)
            ->orderBy('due_date')->orderBy('id')->limit(self::UNPAID_MAX)->get();

        return array_values($invoices->map(fn (Invoice $invoice): array => $this->row($invoice))->all());
    }

    /**
     * All of them, newest first.
     *
     * @param  non-empty-list<int>  $contactIds
     * @return array{data: list<CustomerInvoiceRow>, prev_page_url: string|null, next_page_url: string|null}
     */
    public function page(array $contactIds): array
    {
        return CursorPage::of($this->visible($contactIds)->orderByDesc('id')->cursorPaginate(self::PER_PAGE), fn (Invoice $invoice): array => $this->row($invoice));
    }

    /**
     * @param  non-empty-list<int>  $contactIds
     */
    public function find(array $contactIds, int $id): ?Invoice
    {
        return $this->visible($contactIds)->find($id);
    }

    /**
     * @param  non-empty-list<int>  $contactIds
     * @return Builder<Invoice>
     */
    private function visible(array $contactIds): Builder
    {
        return Invoice::query()->whereIn('contact_id', $contactIds)->whereNotIn('status', [InvoiceStatus::Draft, InvoiceStatus::Discarded, InvoiceStatus::Void]);
    }

    /**
     * @return CustomerInvoiceRow
     */
    private function row(Invoice $invoice): array
    {
        $isUnpaid = $this->states->isUnpaid($invoice);

        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'title' => $invoice->title,
            'date' => $this->formatter->day($invoice->issue_date),
            'dueDate' => $this->formatter->day($invoice->due_date),
            'total' => $this->money->format($invoice->total),
            'balanceDue' => $isUnpaid ? $this->money->format($invoice->balance_due) : null,
            // Not whether it was sent or viewed: that is for staff.
            'state' => match (true) {
                $this->states->of($invoice) === InvoiceState::Overdue => 'overdue',
                $isUnpaid => $invoice->status === InvoiceStatus::PartiallyPaid ? 'partially_paid' : 'unpaid',
                $invoice->status === InvoiceStatus::Credited => 'credited',
                default => 'paid',
            },
        ];
    }
}
