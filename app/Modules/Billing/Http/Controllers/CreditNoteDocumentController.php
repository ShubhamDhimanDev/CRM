<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Billing\Actions\SendCreditNote;
use App\Modules\Billing\Actions\VoidCreditNote;
use App\Modules\Billing\Http\CreditNotePdfResponse;
use App\Modules\Billing\Http\Requests\SendInvoiceRequest;
use App\Modules\Billing\Http\Requests\VoidCreditNoteRequest;
use App\Modules\Billing\Models\CreditNote;
use App\Modules\Billing\Queries\CreditNoteList;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Platform\Actions\ExportList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends and voids credit notes, shows their PDF to staff and exports the list
 * (DES-0023).
 */
class CreditNoteDocumentController extends Controller
{
    public function send(SendInvoiceRequest $request, CreditNote $creditNote, SendCreditNote $sendCreditNote): RedirectResponse
    {
        Gate::authorize('send', $creditNote);

        $sent = $sendCreditNote->handle($this->actor($request), $creditNote, $request->message());
        $number = ['number' => $sent->creditNote->number];

        Inertia::flash('toast', $sent->message->status === MessageStatus::Skipped
            ? ['type' => 'warning', 'message' => __('Credit note :number was not sent. :reason', [...$number, 'reason' => $sent->message->error])]
            : ['type' => 'success', 'message' => __('Credit note :number is on its way to :address.', [...$number, 'address' => $sent->message->to_address])]);

        return to_route('invoices.show', $creditNote->invoice_id);
    }

    public function void(VoidCreditNoteRequest $request, CreditNote $creditNote, VoidCreditNote $voidCreditNote): RedirectResponse
    {
        Gate::authorize('void', $creditNote);

        $void = $voidCreditNote->handle($this->actor($request), $creditNote, $request->reason());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Credit note :number is void.', ['number' => $void->number])]);

        return to_route('invoices.show', $creditNote->invoice_id);
    }

    public function pdf(CreditNote $creditNote, CreditNotePdfResponse $pdfResponse): Response
    {
        Gate::authorize('view', $creditNote);

        return $pdfResponse->handle($creditNote);
    }

    /**
     * `ExportList` checks the list's export permission.
     */
    public function export(Request $request, ExportList $exportList): Response
    {
        return $exportList->handle($request, CreditNoteList::KEY);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
