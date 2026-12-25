<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Payments\Actions\StartCheckout;
use App\Modules\Payments\Http\Requests\StartPaymentRequest;
use App\Modules\Platform\Data\OpenedPublicLink;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Paying an invoice through its public link (DES-0011 "Payments: flows").
 * The middleware `public_link` lets only working links pass.
 */
class OnlinePaymentController extends Controller
{
    /**
     * Sends the customer to the payment page of the provider.
     *
     * @throws ValidationException
     */
    public function store(StartPaymentRequest $request, StartCheckout $startCheckout): Response
    {
        $opened = OpenedPublicLink::of($request);
        abort_unless($opened->subject instanceof Invoice, 404);
        $page = $opened->link->url();

        // Their own card or money must not end up on a customer's invoice by mistake.
        if ($request->user() !== null) {
            throw ValidationException::withMessages(['payment' => __('Only the customer can pay here. You are signed in as staff.')])->redirectTo($page);
        }

        try {
            return Inertia::location($startCheckout->handle(
                $opened->subject,
                $request->string('gateway')->toString(),
                $request->string('amount')->toString(),
                $page,
            ));
        } catch (ValidationException $exception) {
            throw $exception->redirectTo($page);
        }
    }
}
