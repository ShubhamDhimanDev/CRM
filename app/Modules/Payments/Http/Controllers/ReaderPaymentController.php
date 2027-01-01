<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Payments\Actions\CancelReaderPayment;
use App\Modules\Payments\Actions\CheckReaderPayment;
use App\Modules\Payments\Actions\StartReaderPayment;
use App\Modules\Payments\Contracts\ReaderPaymentRefused;
use App\Modules\Payments\Enums\CheckoutStatus;
use App\Modules\Payments\Http\Requests\StartReaderPaymentRequest;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentCheckout;
use App\Modules\Platform\Contracts\MoneyFormatter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use RuntimeException;

/**
 * Payments on a card reader from the invoice page (DES-0040, #47).
 */
class ReaderPaymentController extends Controller
{
    public function store(StartReaderPaymentRequest $request, Invoice $invoice, StartReaderPayment $startReaderPayment): RedirectResponse
    {
        Gate::authorize('create', [Payment::class, $invoice]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $startReaderPayment->handle($user, $invoice, $request->string('amount')->toString(), $request->string('reader')->toString());

        return to_route('invoices.show', $invoice);
    }

    /**
     * The page asks this every few seconds while the reader waits.
     */
    public function check(PaymentCheckout $checkout, CheckReaderPayment $checkReaderPayment): JsonResponse
    {
        $this->authorizeReader($checkout);

        try {
            $checkout = $checkReaderPayment->handle($checkout);
        } catch (RuntimeException) {
            // `CallProvider` has logged it, and the page asks again in a moment.
        }

        return new JsonResponse([
            'isWaiting' => in_array($checkout->status, [CheckoutStatus::Pending, CheckoutStatus::Open], true),
            'isPaid' => $checkout->status === CheckoutStatus::Completed,
            'failure' => $checkout->status === CheckoutStatus::Failed ? $checkout->failure_reason ?? __('The payment did not work.') : null,
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function cancel(PaymentCheckout $checkout, CancelReaderPayment $cancelReaderPayment, MoneyFormatter $moneyFormatter): RedirectResponse
    {
        $this->authorizeReader($checkout);

        try {
            $checkout = $cancelReaderPayment->handle($checkout);
        } catch (ReaderPaymentRefused $refusal) {
            throw ValidationException::withMessages(['payment' => $refusal->getMessage()]);
        } catch (RuntimeException $exception) {
            report($exception);

            throw ValidationException::withMessages(['payment' => __('The payment provider gave no answer, so the payment may still be open. Try again in a moment.')]);
        }

        Inertia::flash('toast', $checkout->status === CheckoutStatus::Completed
            ? ['type' => 'warning', 'message' => __('The customer had already paid :amount.', ['amount' => $moneyFormatter->format($checkout->amount)])]
            : ['type' => 'success', 'message' => __('Card payment cancelled. Nothing was charged.')]);

        return to_route('invoices.show', $checkout->invoice_id);
    }

    private function authorizeReader(PaymentCheckout $checkout): void
    {
        abort_if($checkout->reader_id === null, 404);
        Gate::authorize('create', [Payment::class, $checkout->invoice]);
    }
}
