<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Billing\Actions\IssueInvoice;
use App\Modules\Billing\Actions\SendInvoice;
use App\Modules\Billing\Actions\VoidInvoice;
use App\Modules\Billing\Http\InvoicePdfResponse;
use App\Modules\Billing\Http\Requests\SendInvoiceRequest;
use App\Modules\Billing\Http\Requests\VoidInvoiceRequest;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Queries\InvoicePdf;
use App\Modules\Communications\Enums\MessageStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Issues, sends and voids invoices and shows their PDF to staff (DES-0011
 * "Billing Actions", TASK-0104, TASK-0105).
 */
class InvoiceDocumentController extends Controller
{
    public function issue(Request $request, Invoice $invoice, IssueInvoice $issueInvoice, InvoicePdf $invoicePdf): RedirectResponse
    {
        Gate::authorize('issue', $invoice);

        $issued = $issueInvoice->handle($this->actor($request), $invoice);
        $number = ['number' => $issued->number];

        Inertia::flash('toast', $invoicePdf->storedPath($issued) === null
            ? ['type' => 'warning', 'message' => __('Invoice :number is issued, but its PDF could not be made yet. Open the PDF to try again.', $number)]
            : ['type' => 'success', 'message' => __('Invoice :number is issued.', $number)]);

        return to_route('invoices.show', $issued);
    }

    public function send(SendInvoiceRequest $request, Invoice $invoice, SendInvoice $sendInvoice): RedirectResponse
    {
        Gate::authorize('send', $invoice);

        $sent = $sendInvoice->handle($this->actor($request), $invoice, $request->message());
        $number = ['number' => $sent->invoice->number];

        Inertia::flash('toast', $sent->message->status === MessageStatus::Skipped
            ? ['type' => 'warning', 'message' => __('Invoice :number was not sent. :reason', [...$number, 'reason' => $sent->message->error])]
            : ['type' => 'success', 'message' => __('Invoice :number is on its way to :address.', [...$number, 'address' => $sent->message->to_address])]);

        return to_route('invoices.show', $sent->invoice);
    }

    public function void(VoidInvoiceRequest $request, Invoice $invoice, VoidInvoice $voidInvoice): RedirectResponse
    {
        Gate::authorize('void', $invoice);

        $void = $voidInvoice->handle($this->actor($request), $invoice, $request->reason());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invoice :number is void.', ['number' => $void->number])]);

        return to_route('invoices.show', $void);
    }

    public function pdf(Invoice $invoice, InvoicePdfResponse $pdfResponse): Response
    {
        Gate::authorize('view', $invoice);

        return $pdfResponse->current($invoice);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
