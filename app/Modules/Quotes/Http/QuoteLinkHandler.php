<?php

namespace App\Modules\Quotes\Http;

use App\Modules\Platform\Contracts\PublicLinkHandler;
use App\Modules\Platform\Models\PublicLink;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Quotes\Queries\CustomerQuote;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What the customer sees behind the link of a quote (DES-0009 "Public
 * links"): the quote with its PDF, and the form to accept it.
 */
class QuoteLinkHandler implements PublicLinkHandler
{
    public function __construct(private readonly CustomerQuote $customerQuote) {}

    public static function purpose(): string
    {
        return Quote::LINK_PURPOSE;
    }

    public function allows(PublicLink $link, Model $subject): bool
    {
        return $subject instanceof Quote && in_array($subject->status, [QuoteStatus::Sent, QuoteStatus::Accepted], true);
    }

    public function closedReason(PublicLink $link, Model $subject): ?string
    {
        return $subject instanceof Quote ? $this->customerQuote->closedReason($subject) : null;
    }

    public function viewed(PublicLink $link, Model $subject): void
    {
        // The link itself counts its views; a quote keeps nothing more.
    }

    public function show(Request $request, PublicLink $link, Model $subject): Response
    {
        abort_unless($subject instanceof Quote, 404);

        return Inertia::render('quotes/public/show', [
            'token' => $link->token,
            'quote' => $this->customerQuote->handle($subject),
            'contact' => $this->customerQuote->contact(),
            'isStaff' => $request->user() !== null,
        ]);
    }
}
