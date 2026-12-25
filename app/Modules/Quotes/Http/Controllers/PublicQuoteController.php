<?php

namespace App\Modules\Quotes\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Data\OpenedPublicLink;
use App\Modules\Quotes\Actions\AcceptQuote;
use App\Modules\Quotes\Http\QuotePdfResponse;
use App\Modules\Quotes\Http\Requests\AcceptQuoteRequest;
use App\Modules\Quotes\Models\Quote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * What a customer does through the link of a quote (DES-0009 "Public
 * links"). The middleware `public_link` lets only working links pass.
 */
class PublicQuoteController extends Controller
{
    /**
     * The PDF that was sent.
     */
    public function pdf(Request $request, QuotePdfResponse $pdfResponse): Response
    {
        $quote = OpenedPublicLink::of($request)->subject;
        abort_unless($quote instanceof Quote, 404);

        return $pdfResponse->stored($quote);
    }

    /**
     * @throws ValidationException
     */
    public function accept(AcceptQuoteRequest $request, AcceptQuote $acceptQuote): RedirectResponse
    {
        $opened = OpenedPublicLink::of($request);
        abort_unless($opened->subject instanceof Quote, 404);
        $page = $opened->link->url();

        // The record must show that the customer agreed, not a colleague.
        if ($request->user() !== null) {
            throw ValidationException::withMessages(['quote' => __('Only the customer can accept this quote. You are signed in as staff.')])->redirectTo($page);
        }

        try {
            $acceptQuote->handle($opened->subject, $request->acceptance());
        } catch (ValidationException $exception) {
            throw $exception->redirectTo($page);
        }

        return redirect($page);
    }
}
