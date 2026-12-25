<?php

namespace App\Modules\Quotes\Actions;

use App\Models\User;
use App\Modules\Quotes\Data\SentQuote;
use App\Modules\Quotes\Enums\QuoteState;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Quotes\Queries\QuotePdf;
use App\Modules\Quotes\Queries\QuoteStates;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Emails a sent quote again, with the same PDF and link (DES-0009 "Quotes"),
 * also when its first email failed. The caller authorises `send` on the
 * quote.
 */
class ResendQuote
{
    public function __construct(
        private readonly EmailQuote $emailQuote,
        private readonly QuotePdf $quotePdf,
        private readonly QuoteStates $states,
    ) {}

    /**
     * @param  string|null  $message  What the sender writes above the text of the email
     *
     * @throws ValidationException keyed `quote` or `message`
     */
    public function handle(?User $actor, Quote $quote, ?string $message = null): SentQuote
    {
        $note = $this->emailQuote->note($message);

        $quote = DB::transaction(function () use ($quote): Quote {
            $quote = Quote::query()->lockForUpdate()->findOrFail($quote->id);
            $state = $this->states->of($quote);

            $refusal = match (true) {
                $state === QuoteState::Expired => __('This quote has expired. Make a new version to send it again.'),
                $state !== QuoteState::Sent => __('Only a sent quote can be sent again.'),
                $this->quotePdf->storedPath($quote) === null => __('The PDF of this quote is missing. Tell your administrator, or make a new version of the quote.'),
                default => null,
            };

            if ($refusal !== null) {
                throw ValidationException::withMessages(['quote' => $refusal]);
            }

            $this->emailQuote->link($quote);

            return $quote;
        });

        return new SentQuote($quote, $this->emailQuote->handle($quote, $actor, $note));
    }
}
