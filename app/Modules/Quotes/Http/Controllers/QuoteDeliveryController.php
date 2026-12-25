<?php

namespace App\Modules\Quotes\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Quotes\Actions\ResendQuote;
use App\Modules\Quotes\Actions\SendQuote;
use App\Modules\Quotes\Data\SentQuote;
use App\Modules\Quotes\Http\QuotePdfResponse;
use App\Modules\Quotes\Http\Requests\SendQuoteRequest;
use App\Modules\Quotes\Models\Quote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends quotes to customers and shows their PDF to staff (DES-0009 "Quotes",
 * TASK-0098).
 */
class QuoteDeliveryController extends Controller
{
    public function send(SendQuoteRequest $request, Quote $quote, SendQuote $sendQuote): RedirectResponse
    {
        Gate::authorize('send', $quote);

        return $this->toQuote($sendQuote->handle($this->actor($request), $quote, $request->message()));
    }

    public function resend(SendQuoteRequest $request, Quote $quote, ResendQuote $resendQuote): RedirectResponse
    {
        Gate::authorize('send', $quote);

        return $this->toQuote($resendQuote->handle($this->actor($request), $quote, $request->message()));
    }

    public function pdf(Quote $quote, QuotePdfResponse $pdfResponse): Response
    {
        Gate::authorize('view', $quote);

        return $pdfResponse->current($quote);
    }

    /**
     * Back to the quote, saying whether the customer gets an email.
     */
    private function toQuote(SentQuote $sent): RedirectResponse
    {
        $number = ['number' => $sent->quote->number];
        $message = $sent->message;

        Inertia::flash('toast', match (true) {
            $message === null => ['type' => 'warning', 'message' => __('Quote :number counts as sent, but its email could not be made. Send it again.', $number)],
            $message->status === MessageStatus::Skipped => ['type' => 'warning', 'message' => __('Quote :number counts as sent, but no email went out. :reason', [...$number, 'reason' => $message->error])],
            default => ['type' => 'success', 'message' => __('Quote :number is on its way to :address.', [...$number, 'address' => $message->to_address])],
        });

        return to_route('quotes.show', $sent->quote);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
