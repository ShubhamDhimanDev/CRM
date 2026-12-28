<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Billing\Actions\IssueCreditNote;
use App\Modules\Billing\Actions\PriceCreditNote;
use App\Modules\Billing\Http\Requests\CalculateCreditNoteRequest;
use App\Modules\Billing\Http\Requests\CreditNoteRequest;
use App\Modules\Billing\Models\CreditNote;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Queries\CreditNoteForm;
use App\Modules\Billing\Queries\CreditNoteList;
use App\Modules\Catalogue\Queries\TaxChoices;
use App\Modules\Platform\Queries\ListExport;
use App\Modules\Platform\Queries\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The credit notes list and the form that credits an invoice (DES-0023). A
 * credit note has no page of its own; the page of its invoice shows it.
 */
class CreditNoteController extends Controller
{
    public function index(Request $request, ListQuery $listQuery, ListExport $listExport): Response
    {
        return Inertia::render('billing/credit-notes/index', [
            ...$listQuery->page($request, CreditNoteList::KEY),
            'can' => ['export' => $listExport->isAllowed($this->actor($request), CreditNoteList::KEY)],
        ]);
    }

    public function show(CreditNote $creditNote): RedirectResponse
    {
        Gate::authorize('view', $creditNote);

        return redirect()->to(route('invoices.show', $creditNote->invoice_id, absolute: false).'#credit-notes');
    }

    public function create(Invoice $invoice, CreditNoteForm $form, TaxChoices $taxChoices): Response|RedirectResponse
    {
        Gate::authorize('create', [CreditNote::class, $invoice]);

        if (! in_array($invoice->status, IssueCreditNote::CREDITABLE, true)) {
            return to_route('invoices.show', $invoice);
        }

        return Inertia::render('billing/credit-notes/create', [
            'invoice' => $form->for($invoice),
            'taxLabel' => $taxChoices->label(),
        ]);
    }

    /**
     * The tax and totals of what the form holds now, and what the customer
     * then has to pay, without saving it.
     */
    public function calculate(CalculateCreditNoteRequest $request, Invoice $invoice, PriceCreditNote $priceCreditNote): JsonResponse
    {
        Gate::authorize('create', [CreditNote::class, $invoice]);

        $priced = $priceCreditNote->handle($invoice, $request->amounts());

        return response()->json([
            'lines' => array_map(fn (array $line): array => [
                'id' => $line['line']->id,
                'net' => $line['net']->storageValue(),
                'tax' => $line['tax']->storageValue(),
                'total' => $line['total']->storageValue(),
            ], $priced->lines),
            'netTotal' => $priced->net->storageValue(),
            'taxTotal' => $priced->tax->storageValue(),
            'total' => $priced->total->storageValue(),
            'balanceAfter' => (clone $invoice)->fill(['credited_total' => $invoice->credited_total->plus($priced->total)])->balance()->storageValue(),
        ]);
    }

    public function store(CreditNoteRequest $request, Invoice $invoice, IssueCreditNote $issueCreditNote): RedirectResponse
    {
        Gate::authorize('create', [CreditNote::class, $invoice]);

        $creditNote = $issueCreditNote->handle($this->actor($request), $invoice, $request->content());
        $number = ['number' => $creditNote->number];

        Inertia::flash('toast', $creditNote->pdf_path === null
            ? ['type' => 'warning', 'message' => __('Credit note :number is issued, but its PDF could not be made yet. Open the PDF to try again.', $number)]
            : ['type' => 'success', 'message' => __('Credit note :number is issued.', $number)]);

        return to_route('invoices.show', $invoice);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
