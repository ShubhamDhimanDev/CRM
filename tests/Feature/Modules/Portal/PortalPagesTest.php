<?php

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Actions\IssuePublicLink;
use App\Modules\Platform\Data\Settings\ModuleSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Models\PublicLink;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Scheduling\Models\Booking;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['currency' => 'AUD']);
    $this->contact = Contact::factory()->create(['first_name' => 'Ada', 'email' => 'ada@example.com', 'email_normalized' => 'ada@example.com']);
    $this->deal = Deal::factory()->for($this->contact)->create(['title' => 'Internal title']);
    $this->stranger = Deal::factory()->for(Contact::factory()->create(['email' => 'eve@example.com', 'email_normalized' => 'eve@example.com']))->create();
    $this->signIn = fn (string $email = 'ada@example.com') => $this->withSession(['portal' => ['email' => $email, 'until' => now()->addHour()->getTimestamp()]]);
    $this->rows = fn (string $route): array => array_column($this->get(route($route))->assertOk()->inertiaProps(str_replace('portal.', '', $route).'.data'), 'id');
});

test('a customer sees their own quotes, invoices and bookings only', function () {
    foreach ([$this->deal, $this->stranger] as $deal) {
        $made[] = [
            Quote::factory()->forDeal($deal)->sent()->totalling('100')->create()->id,
            Invoice::factory()->forDeal($deal)->issued()->totalling('100')->create()->id,
            Booking::factory()->forDeal($deal)->create()->id,
        ];
    }
    ($this->signIn)();

    expect(($this->rows)('portal.quotes'))->toBe([$made[0][0]])
        ->and(($this->rows)('portal.invoices'))->toBe([$made[0][1]])
        ->and(($this->rows)('portal.bookings'))->toBe([$made[0][2]]);

    $this->get(route('portal.overview'))->assertInertia(fn (AssertableInertia $page) => $page
        ->has('quotes', 1)->where('quotes.0.id', $made[0][0])
        ->has('invoices', 1)->where('invoices.0.id', $made[0][1])
        ->has('bookings', 1)->where('bookings.0.id', $made[0][2]));

    $this->get(route('portal.quotes.open', $made[1][0]))->assertNotFound();
    $this->get(route('portal.invoices.open', $made[1][1]))->assertNotFound();
    expect(PublicLink::query()->count())->toBe(0);
});

test('contacts with the same address are one customer', function () {
    $partner = Deal::factory()->for(Contact::factory()->create(['email' => 'ada@example.com', 'email_normalized' => 'ada@example.com']))->create();
    $ids = [Quote::factory()->forDeal($this->deal)->sent()->create()->id, Quote::factory()->forDeal($partner)->sent()->create()->id];
    ($this->signIn)();

    expect(($this->rows)('portal.quotes'))->toEqualCanonicalizing($ids);
});

test('drafts and withdrawn documents stay hidden', function () {
    $quotes = [Quote::factory()->forDeal($this->deal)->create(), Quote::factory()->forDeal($this->deal)->cancelled()->create()];
    $invoices = [Invoice::factory()->forDeal($this->deal)->create(), Invoice::factory()->forDeal($this->deal)->issued()->void()->create(), Invoice::factory()->forDeal($this->deal)->discarded()->create()];
    ($this->signIn)();

    expect(($this->rows)('portal.quotes'))->toBe([])->and(($this->rows)('portal.invoices'))->toBe([]);

    foreach ($quotes as $quote) {
        $this->get(route('portal.quotes.open', $quote))->assertNotFound();
    }
    foreach ($invoices as $invoice) {
        $this->get(route('portal.invoices.open', $invoice))->assertNotFound();
    }
});

test('the overview leaves out what needs nothing any more', function () {
    Quote::factory()->forDeal($this->deal)->accepted()->create();
    Quote::factory()->forDeal($this->deal)->sent()->create(['valid_until' => now()->subDays(3)->format('Y-m-d')]);
    Invoice::factory()->forDeal($this->deal)->issued()->totalling('100')->create(['status' => 'paid', 'amount_paid' => '100', 'balance_due' => '0']);
    Booking::factory()->forDeal($this->deal)->cancelled()->create();
    Booking::factory()->forDeal($this->deal)->create(['starts_at' => now()->subDays(2)]);
    ($this->signIn)();

    $this->get(route('portal.overview'))->assertInertia(fn (AssertableInertia $page) => $page->has('quotes', 0)->has('invoices', 0)->has('bookings', 0));
    expect(($this->rows)('portal.quotes'))->toHaveCount(2)->and(($this->rows)('portal.bookings'))->toHaveCount(2);
});

test('a booking tells no more than the emails about it', function () {
    Booking::factory()->forDeal($this->deal)->for(User::factory()->create(['name' => 'Grace Hopper']), 'technician')
        ->create(['notes' => 'Secret note', 'address_line1' => '1 Main St', 'locality' => 'Perth', 'postcode' => '6000']);
    ($this->signIn)();

    $response = $this->get(route('portal.bookings'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('bookings.data.0.technician', 'Grace')
        ->where('bookings.data.0.address', '1 Main St, Perth 6000'));

    expect($response->content())->not->toContain('Hopper')->not->toContain('Secret note')->not->toContain('Internal title');
});

test('a quote opens on the page its email links to', function () {
    $quote = Quote::factory()->forDeal($this->deal)->sent()->create();
    ($this->signIn)();

    $address = $this->get(route('portal.quotes.open', $quote))->assertRedirect()->headers->get('Location');

    $this->get($address)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('quotes/public/show')->where('quote.number', $quote->number)->where('portalUrl', '/portal'));
    expect(PublicLink::query()->sole()->expires_at->isAfter(now()->addDays(59)))->toBeTrue();
});

test('an old quote opens although the link in its email ran out', function () {
    $quote = Quote::factory()->forDeal($this->deal)->accepted()->create(['valid_until' => now()->subYear()->format('Y-m-d')]);
    $old = app(IssuePublicLink::class)->handle($quote, Quote::LINK_PURPOSE, now()->subMonths(11));
    ($this->signIn)();

    $address = $this->get(route('portal.quotes.open', $quote))->assertRedirect()->headers->get('Location');

    $this->get($address)->assertOk();
    $this->get($old->url())->assertGone();
    $this->travel(25)->hours();
    $this->get($address)->assertGone();
});

test('an invoice opens on its page and counts as viewed', function () {
    $invoice = Invoice::factory()->forDeal($this->deal)->issued()->sent()->totalling('100')->create(['seller' => ['name' => 'Shop'], 'customer' => ['display_name' => 'Ada']]);
    ($this->signIn)();

    $address = $this->get(route('portal.invoices.open', $invoice))->assertRedirect()->headers->get('Location');

    $this->get($address)->assertOk();
    expect($invoice->refresh()->viewed_at)->not->toBeNull();
});

test('a switched-off module has no list', function () {
    storeSettings(ModuleSettings::class, ['states' => ['scheduling' => false]]);
    Booking::factory()->forDeal($this->deal)->create();
    ($this->signIn)();

    $this->get(route('portal.bookings'))->assertNotFound();
    $this->get(route('portal.overview'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('bookings', null)->where('sections', ['quotes', 'billing']));
});

test('the pages of a list follow each other', function () {
    Booking::factory()->forDeal($this->deal)->count(21)->create();
    ($this->signIn)();

    $next = $this->get(route('portal.bookings'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('bookings.data', 20))->inertiaProps('bookings.next_page_url');
    $this->get($next)->assertInertia(fn (AssertableInertia $page) => $page->has('bookings.data', 1));
});
