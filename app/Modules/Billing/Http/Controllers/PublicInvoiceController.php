<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Enums\CreditNoteStatus;
use App\Modules\Billing\Http\CreditNotePdfResponse;
use App\Modules\Billing\Http\InvoicePdfResponse;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Platform\Data\OpenedPublicLink;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * What a customer does through the link of an invoice (DES-0009 "Public
 * links"). The middleware `public_link` lets only working links pass; the
 * page itself comes from `InvoiceLinkHandler`, paying belongs to Payments.
 */
class PublicInvoiceController extends Controller
{
    /**
     * The PDF of the issued invoice.
     */
    public function pdf(Request $request, InvoicePdfResponse $pdfResponse): Response
    {
        $invoice = OpenedPublicLink::of($request)->subject;
        abort_unless($invoice instanceof Invoice, 404);

        return $pdfResponse->issued($invoice);
    }

    /**
     * The PDF of a credit note on this invoice, unless it is void.
     */
    public function creditNotePdf(Request $request, string $token, int $creditNote, CreditNotePdfResponse $pdfResponse): Response
    {
        $invoice = OpenedPublicLink::of($request)->subject;
        abort_unless($invoice instanceof Invoice, 404);

        return $pdfResponse->handle($invoice->creditNotes()->where('status', CreditNoteStatus::Issued)->findOrFail($creditNote));
    }
}
