<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Activities\Queries\Timeline;
use App\Modules\Billing\Actions\CreateInvoiceForDeal;
use App\Modules\Billing\Actions\DiscardInvoiceDraft;
use App\Modules\Billing\Actions\IssueCreditNote;
use App\Modules\Billing\Actions\PriceInvoice;
use App\Modules\Billing\Actions\SaveInvoiceDraft;
use App\Modules\Billing\Actions\SendInvoice;
use App\Modules\Billing\Actions\VoidInvoice;
use App\Modules\Billing\Contracts\InvoicePanelRegistry;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Http\Requests\InvoiceRequest;
use App\Modules\Billing\Models\CreditNote;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Queries\InvoiceDetails;
use App\Modules\Billing\Queries\InvoiceList;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Queries\TaxChoices;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Queries\ListExport;
use App\Modules\Platform\Queries\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The invoices list, the invoice page and the form of a draft with their
 * writes (DES-0011 "Billing Actions", TASK-0110).
 */
class InvoiceController extends Controller
{
    public function index(Request $request, ListQuery $listQuery, ListExport $listExport): Response
    {
        $user = $this->actor($request);

        return Inertia::render('billing/invoices/index', [
            ...$listQuery->page($request, InvoiceList::KEY),
            'can' => ['export' => $listExport->isAllowed($user, InvoiceList::KEY)],
        ]);
    }

    public function store(Request $request, Deal $deal, CreateInvoiceForDeal $createInvoiceForDeal): RedirectResponse
    {
        Gate::authorize(Invoice::CREATE_PERMISSION);
        Gate::authorize('view', $deal);

        $user = $this->actor($request);
        $invoice = $createInvoiceForDeal->handle($user, $deal);

        $this->toast(__('Invoice draft created.'));

        // The invoice belongs to the deal's owner, whose invoices the user may not see.
        return $user->can('update', $invoice) ? to_route('invoices.edit', $invoice) : to_route('deals.show', $deal);
    }

    public function show(Request $request, Invoice $invoice, InvoiceDetails $details, InvoicePanelRegistry $panels, TaxChoices $taxChoices, Timeline $timeline): Response
    {
        $user = $this->actor($request);
        Gate::authorize('view', $invoice);

        return Inertia::render('billing/invoices/show', [
            'invoice' => $details->handle($invoice, $user),
            'panels' => $panels->forInvoice($invoice, $user),
            'history' => $timeline->about($user, $invoice),
            'taxLabel' => $taxChoices->label(),
            'can' => $this->abilities($user, $invoice),
        ]);
    }

    public function edit(Request $request, Invoice $invoice, InvoiceDetails $details, TaxChoices $taxChoices): Response|RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('update', $invoice);

        if ($invoice->status !== InvoiceStatus::Draft) {
            return to_route('invoices.show', $invoice);
        }

        return Inertia::render('billing/invoices/edit', [
            'invoice' => $details->handle($invoice, $user),
            'tax' => $taxChoices->forLines($invoice->lines->pluck('tax_rate_key')->all()),
            'can' => [
                ...$this->abilities($user, $invoice),
                'searchCatalogue' => $user->can(CatalogueItem::VIEW_PERMISSION),
                'viewCost' => $user->can(CatalogueItem::VIEW_COST_PERMISSION),
            ],
        ]);
    }

    public function update(InvoiceRequest $request, Invoice $invoice, SaveInvoiceDraft $saveInvoiceDraft): RedirectResponse
    {
        Gate::authorize('update', $invoice);

        $saveInvoiceDraft->handle($this->actor($request), $invoice, $request->content());

        $this->toast(__('Invoice draft saved.'));

        return to_route('invoices.edit', $invoice);
    }

    public function destroy(Request $request, Invoice $invoice, DiscardInvoiceDraft $discardInvoiceDraft): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('update', $invoice);

        $deal = $invoice->deal;
        $discardInvoiceDraft->handle($user, $invoice);

        $this->toast(__('Invoice draft discarded.'));

        return ! $deal->trashed() && $user->can('view', $deal) ? to_route('deals.show', $deal) : to_route('invoices.index');
    }

    /**
     * The totals of what the form holds now, without saving it.
     */
    public function calculate(InvoiceRequest $request, Invoice $invoice, PriceInvoice $priceInvoice): JsonResponse
    {
        Gate::authorize('update', $invoice);

        return response()->json($priceInvoice->handle($invoice, $request->content(), isPreview: true)->totals->toArray());
    }

    /**
     * What the user may do with the invoice as it is now.
     *
     * @return array{update: bool, issue: bool, send: bool, void: bool, credit: bool}
     */
    private function abilities(User $user, Invoice $invoice): array
    {
        $isDraft = $invoice->status === InvoiceStatus::Draft;

        return [
            'update' => $isDraft && $user->can('update', $invoice),
            'issue' => $isDraft && ! $invoice->deal->trashed() && $user->can('issue', $invoice),
            'send' => in_array($invoice->status, SendInvoice::SENDABLE, true) && $user->can('send', $invoice),
            'void' => in_array($invoice->status, VoidInvoice::VOIDABLE, true)
                && $invoice->amount_paid->isZero()
                && $invoice->credited_total->isZero()
                && $user->can('void', $invoice),
            'credit' => in_array($invoice->status, IssueCreditNote::CREDITABLE, true) && $user->can('create', [CreditNote::class, $invoice]),
        ];
    }

    private function toast(string $message): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
