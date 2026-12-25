<?php

namespace App\Modules\Quotes\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Queries\TaxChoices;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Queries\ListExport;
use App\Modules\Platform\Queries\ListQuery;
use App\Modules\Quotes\Actions\CancelQuote;
use App\Modules\Quotes\Actions\CreateQuote;
use App\Modules\Quotes\Actions\PriceQuote;
use App\Modules\Quotes\Actions\ReviseQuote;
use App\Modules\Quotes\Actions\SaveQuote;
use App\Modules\Quotes\Enums\QuoteState;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Http\Requests\QuoteRequest;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Quotes\Queries\QuoteDetails;
use App\Modules\Quotes\Queries\QuoteList;
use App\Modules\Quotes\Queries\QuoteStates;
use App\Modules\Quotes\Queries\QuoteVersions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The quotes list, the quote page, the builder and their writes (DES-0009
 * "Quotes"; pages in TASK-0099 and TASK-0100). The list shows what the user
 * may see; the record routes use `QuotePolicy`.
 */
class QuoteController extends Controller
{
    public function index(Request $request, ListQuery $listQuery, ListExport $listExport): Response
    {
        $user = $this->actor($request);

        return Inertia::render('quotes/index', [
            ...$listQuery->page($request, QuoteList::KEY),
            'can' => ['export' => $listExport->isAllowed($user, QuoteList::KEY)],
        ]);
    }

    public function store(Request $request, Deal $deal, CreateQuote $createQuote): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize(Quote::CREATE_PERMISSION);
        Gate::authorize('view', $deal);

        return $this->toBuilder($user, $createQuote->handle($user, $deal));
    }

    public function show(Request $request, Quote $quote, QuoteDetails $details, QuoteStates $states, QuoteVersions $versions, TaxChoices $taxChoices): Response
    {
        $user = $this->actor($request);
        Gate::authorize('view', $quote);

        return Inertia::render('quotes/show', [
            'quote' => $details->handle($quote, $user),
            'versions' => $versions->handle($quote, $user),
            'taxLabel' => $taxChoices->label(),
            'can' => $this->abilities($user, $quote, $states),
        ]);
    }

    public function edit(Request $request, Quote $quote, QuoteDetails $details, QuoteStates $states, TaxChoices $taxChoices): Response|RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('update', $quote);

        if ($quote->status !== QuoteStatus::Draft) {
            return to_route('quotes.show', $quote);
        }

        return Inertia::render('quotes/edit', [
            'quote' => $details->handle($quote, $user),
            'tax' => $taxChoices->forLines($quote->lines->pluck('tax_rate_key')->all()),
            'can' => [
                ...$this->abilities($user, $quote, $states),
                'searchCatalogue' => $user->can(CatalogueItem::VIEW_PERMISSION),
                'viewCost' => $user->can(CatalogueItem::VIEW_COST_PERMISSION),
            ],
        ]);
    }

    public function update(QuoteRequest $request, Quote $quote, SaveQuote $saveQuote): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('update', $quote);

        $saveQuote->handle($user, $quote, $request->content());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Quote :number saved.', ['number' => $quote->number])]);

        return to_route('quotes.edit', $quote);
    }

    /**
     * The totals of what the builder holds now, without saving it.
     */
    public function calculate(QuoteRequest $request, PriceQuote $priceQuote, QuoteDetails $details): JsonResponse
    {
        $user = $this->actor($request);
        $quote = Quote::query()->findOrFail($request->integer('quote_id'));
        Gate::authorize('update', $quote);

        return response()->json($details->preview($priceQuote->handle($quote, $request->content(), isPreview: true), $user));
    }

    public function revise(Request $request, Quote $quote, ReviseQuote $reviseQuote): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('update', $quote);

        $revision = $reviseQuote->handle($user, $quote);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Draft :number is a copy of :original.', ['number' => $revision->number, 'original' => $quote->number])]);

        return $this->toBuilder($user, $revision);
    }

    public function cancel(Request $request, Quote $quote, CancelQuote $cancelQuote): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('update', $quote);

        $cancelQuote->handle($user, $quote);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Quote :number cancelled.', ['number' => $quote->number])]);

        return to_route('quotes.show', $quote);
    }

    /**
     * To the builder, or back to the deal for a user who may write quotes on
     * it but not see this one, because the quote belongs to the deal's owner.
     */
    private function toBuilder(User $user, Quote $quote): RedirectResponse
    {
        return $user->can('update', $quote) ? to_route('quotes.edit', $quote) : to_route('deals.show', $quote->deal_id);
    }

    /**
     * What the user may do with the quote as it is now. A closed deal takes
     * no new quotes, so its quotes are neither sent nor revised.
     *
     * @return array{update: bool, send: bool, resend: bool, revise: bool, cancel: bool}
     */
    private function abilities(User $user, Quote $quote, QuoteStates $states): array
    {
        $mayUpdate = $user->can('update', $quote);
        $isDealOpen = QuoteDetails::isDealOpen($quote);

        return [
            'update' => $mayUpdate && $quote->status === QuoteStatus::Draft,
            'send' => $isDealOpen && $quote->status === QuoteStatus::Draft && $user->can('send', $quote),
            'resend' => $states->of($quote) === QuoteState::Sent && $user->can('send', $quote),
            'revise' => $isDealOpen && $mayUpdate && $quote->status === QuoteStatus::Sent,
            'cancel' => $mayUpdate && in_array($quote->status, [QuoteStatus::Draft, QuoteStatus::Sent], true),
        ];
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
