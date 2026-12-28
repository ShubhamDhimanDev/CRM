<?php

use App\Modules\Billing\Models\Invoice;
use App\Modules\Platform\Actions\IssuePublicLink;
use App\Modules\Platform\Actions\RevokePublicLinks;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\PublicLink;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

beforeEach(function () {
    MoneyFixtures::business();
    Storage::fake('local');
    $this->quote = MoneyFixtures::quote();
    $this->quote->update(['status' => QuoteStatus::Sent, 'valid_until' => now()->addDays(5)->toDateString()]);
});

it('opens the document of its token only, and tells browsers to keep it private', function () {
    $other = MoneyFixtures::quote();
    $other->update(['status' => QuoteStatus::Sent]);
    MoneyFixtures::link($other);

    $this->get(MoneyFixtures::link($this->quote)->url())
        ->assertOk()
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeaderContains('Cache-Control', 'no-store')
        ->assertInertia(fn (Assert $page) => $page->where('quote.number', $this->quote->number));
});

it('answers 410 for a link that does not work', function (Closure $token) {
    $this->get(route('platform.public_links.show', $token($this->quote)))
        ->assertGone()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (Assert $page) => $page->component('public/link-invalid')->missing('quote')->missing('invoice'));
})->with([
    'expired' => [fn (Quote $quote): string => tap(MoneyFixtures::link($quote))->update(['expires_at' => now()->subSecond()])->token],
    'revoked' => [function (Quote $quote): string {
        $link = MoneyFixtures::link($quote);
        app(RevokePublicLinks::class)->handle($quote);

        return $link->token;
    }],
    'guessed' => [fn (): string => Str::random(40)],
    'the stored hash instead of the token' => [fn (Quote $quote): string => MoneyFixtures::link($quote)->token_hash],
    'a draft again' => [function (Quote $quote): string {
        $quote->update(['status' => QuoteStatus::Draft]);

        return MoneyFixtures::link($quote)->token;
    }],
]);

it('says nothing about a token that was never ours', function () {
    $this->get(route('platform.public_links.show', Str::random(40)))->assertInertia(fn (Assert $page) => $page->where('reason', null));
});

it('does nothing with a form sent through a link that ended', function () {
    $link = MoneyFixtures::link($this->quote);
    $link->update(['revoked_at' => now()]);

    $this->post(route('quotes.public.accept', $link->token), ['name' => 'Pat', 'confirmed' => '1'])->assertRedirect($link->url());

    expect($this->quote->refresh()->status)->toBe(QuoteStatus::Sent);
});

it('does not open one kind of document with the link of another', function () {
    $invoice = MoneyFixtures::issuedInvoice();
    $quoteToken = MoneyFixtures::link($this->quote)->token;
    $invoiceToken = MoneyFixtures::link($invoice)->token;

    $this->get(route('invoices.public.pdf', $quoteToken))->assertGone();
    $this->get(route('quotes.public.pdf', $invoiceToken))->assertGone();
    $this->post(route('quotes.public.accept', $invoiceToken), ['name' => 'Pat', 'confirmed' => '1']);
    $this->post(route('payments.public.pay', $quoteToken), ['gateway' => 'testing', 'amount' => '1']);

    expect($this->quote->refresh()->status)->toBe(QuoteStatus::Sent);
    $this->get(route('invoices.public.pdf', $invoiceToken))->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

it('answers 404 for a stored PDF that is gone, not with a draft', function () {
    $this->get(route('quotes.public.pdf', MoneyFixtures::link($this->quote)->token))->assertNotFound();
});

it('counts the views of the customer only', function () {
    $link = MoneyFixtures::link($this->quote);
    $this->get($link->url());
    $this->get($link->url(), ['X-Inertia' => 'true', 'X-Inertia-Version' => 'any']);
    $this->actingAs(MoneyFixtures::user(DefaultRole::Agent))->get($link->url())->assertOk();

    expect($link->refresh())->view_count->toBe(1)->first_viewed_at->not->toBeNull();
});

it('marks an invoice as viewed at the first visit of the customer', function () {
    $invoice = MoneyFixtures::issuedInvoice();
    $link = MoneyFixtures::link($invoice);
    $this->actingAs(MoneyFixtures::user(DefaultRole::Admin))->get($link->url());
    expect($invoice->refresh()->viewed_at)->toBeNull();

    auth()->logout();
    $this->freezeSecond();
    $this->get($link->url());
    $first = now();
    $this->travel(1)->hours();
    $this->get($link->url());

    expect($invoice->refresh()->viewed_at->equalTo($first))->toBeTrue();
});

it('gives the same address again while the link works, and a new one after it ended', function () {
    $issue = fn (): PublicLink => app(IssuePublicLink::class)->handle($this->quote, Quote::LINK_PURPOSE);
    $first = $issue();
    $again = $issue();
    app(RevokePublicLinks::class)->handle($this->quote);
    $new = $issue();

    expect($again->url())->toBe($first->url())
        ->and($new->url())->not->toBe($first->url())
        ->and(strlen($new->token))->toBe(40);
});

it('stores the token encrypted and never shows it with the model', function () {
    $link = MoneyFixtures::link($this->quote);
    $row = DB::table('public_links')->where('id', $link->id)->first();

    expect(json_encode($row))->not->toContain($link->token)
        ->and($link->toJson())->not->toContain($link->token)->not->toContain($link->token_hash);
});

it('slows down who guesses tokens', function () {
    foreach (range(1, 60) as $ignored) {
        $this->get(route('platform.public_links.show', Str::random(40)))->assertGone();
    }

    $this->get(MoneyFixtures::link($this->quote)->url())->assertTooManyRequests();
});

it('tells the customer that a void invoice need not be paid', function () {
    $invoice = MoneyFixtures::issuedInvoice();
    $link = MoneyFixtures::link($invoice);

    $this->actingAs(MoneyFixtures::user(DefaultRole::Accounts))->post(route('invoices.void', $invoice), ['reason' => 'Internal reason'])->assertSessionHasNoErrors();
    auth()->logout();

    $this->get($link->url())->assertGone()
        ->assertInertia(fn (Assert $page) => $page->where('reason', "Invoice {$invoice->number} was cancelled. You do not have to pay it."))
        ->assertDontSee('Internal reason');
    expect(Invoice::query()->find($invoice->id)->viewed_at)->toBeNull();
});
