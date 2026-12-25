<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Payments\Actions\AcknowledgeRefund;
use App\Modules\Payments\Actions\RecordManualPayment;
use App\Modules\Payments\Actions\ReversePayment;
use App\Modules\Payments\Http\Requests\RecordPaymentRequest;
use App\Modules\Payments\Http\Requests\ReversePaymentRequest;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Platform\Contracts\MoneyFormatter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Payments entered by hand and refunds to confirm (DES-0011 "Payments:
 * flows", TASK-0106, TASK-0107).
 */
class PaymentController extends Controller
{
    public function store(RecordPaymentRequest $request, Invoice $invoice, RecordManualPayment $recordManualPayment, MoneyFormatter $moneyFormatter): RedirectResponse
    {
        Gate::authorize('create', [Payment::class, $invoice]);

        $payment = $recordManualPayment->handle($this->actor($request), $invoice, $request->entry());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Payment of :amount recorded for invoice :number.', [
            'amount' => $moneyFormatter->format($payment->amount),
            'number' => $invoice->number,
        ])]);

        return to_route('invoices.show', $invoice);
    }

    public function reverse(ReversePaymentRequest $request, Payment $payment, ReversePayment $reversePayment, MoneyFormatter $moneyFormatter): RedirectResponse
    {
        Gate::authorize('reverse', $payment);

        $payment = $reversePayment->handle($this->actor($request), $payment, $request->reason());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Payment of :amount undone.', ['amount' => $moneyFormatter->format($payment->amount)])]);

        return to_route('invoices.show', $payment->invoice_id);
    }

    /**
     * Somebody has seen a refund that was made at the payment provider.
     */
    public function acknowledgeRefund(Request $request, PaymentRefund $refund, AcknowledgeRefund $acknowledgeRefund): RedirectResponse
    {
        Gate::authorize('acknowledge', $refund);

        $refund = $acknowledgeRefund->handle($this->actor($request), $refund);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Refund confirmed.')]);

        return to_route('invoices.show', $refund->payment->invoice_id);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
