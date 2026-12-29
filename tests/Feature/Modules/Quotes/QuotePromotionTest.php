<?php

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Queries\CompanyCredit;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Models\Promotion;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Quotes\Queries\AcceptedQuoteForDeal;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

beforeEach(function () {
    MoneyFixtures::business();
    Storage::fake('local');
    Mail::fake();
    MessageTemplate::factory()->create(['key' => 'quote_sent', 'subject' => 'Quote {{quote.number}}', 'body' => 'See {{quote.accept_url}}']);
    $this->actingAs(MoneyFixtures::user(DefaultRole::Admin));
    $this->tyre = CatalogueItem::factory()->create(['name' => 'Tyre']);
    $this->quote = Quote::factory()->forDeal(Deal::factory()->create())->create();
});

/**
 * A line with the tyre, at 100 each.
 *
 * @param  array<string, mixed>  $values
 * @return array<string, mixed>
 */
function tyreLine(string $quantity, array $values = []): array
{
    return MoneyFixtures::line(['catalogue_item_id' => test()->tyre->id, 'quantity' => $quantity, 'unit_price' => '100', ...$values]);
}

/**
 * Saves the lines and gives the total and the promotion of each line and of
 * the quote.
 *
 * @param  list<array<string, mixed>>  $lines
 * @param  array<string, mixed>  $values
 * @return array{string, list<string|null>, string|null}
 */
function savedPrice(array $lines, array $values = []): array
{
    $quote = test()->quote;
    $form = ['lines' => $lines, ...$values];
    $preview = test()->postJson(route('quotes.calculate'), [...$form, 'quote_id' => $quote->id])->assertOk();
    test()->put(route('quotes.update', $quote), $form)->assertSessionHasNoErrors();
    $quote->refresh()->load('lines');

    expect($preview->json('totals.total'))->toBe($quote->total->storageValue())
        ->and($preview->json('totals.promotion'))->toBe($quote->promotion_name)
        ->and(array_column($preview->json('lines'), 'promotion'))->toBe($quote->lines->pluck('promotion_name')->all());

    return [$quote->total->storageValue(), $quote->lines->pluck('promotion_name')->all(), $quote->promotion_name];
}

it('takes off what the promotion gives for the quantity', function (string $quantity, string $total, bool $applies) {
    Promotion::factory()->create();

    expect(savedPrice([tyreLine($quantity)]))->toBe([$total, [$applies ? 'Buy 4, pay for 3' : null], null]);
})->with([
    'too few' => ['3', '300.0000', false],
    'enough' => ['4', '300.0000', true],
    'more, but not twice' => ['7.5', '650.0000', true],
    'twice' => ['8', '600.0000', true],
]);

it('takes an amount off each unit, but never more than the price', function (string $amount, string $total) {
    Promotion::factory()->amountOff($amount)->create();

    expect(savedPrice([tyreLine('2')])[0])->toBe($total);
})->with([['12.50', '175.0000'], ['250', '0.0000']]);

it('gives a line the best promotion only', function () {
    Promotion::factory()->amountOff('10')->create();
    Promotion::factory()->create();

    expect(savedPrice([tyreLine('4'), tyreLine('2')]))->toBe(['480.0000', ['Buy 4, pay for 3', 'Money off'], null]);
});

it('gives no promotion to a line outside its scope', function (Closure $promotion) {
    $promotion(test()->tyre);

    expect(savedPrice([tyreLine('4')]))->toBe(['400.0000', [null], null]);
})->with([
    'other item' => [fn () => Promotion::factory()->forItem(CatalogueItem::factory()->create())->create()],
    'services' => [fn () => Promotion::factory()->create(['scope' => 'services'])],
    'switched off' => [fn () => Promotion::factory()->create(['is_active' => false])],
    'not started' => [fn () => Promotion::factory()->create(['starts_on' => now()->addDay()->toDateString()])],
    'over' => [fn () => Promotion::factory()->create(['ends_on' => now()->subDay()->toDateString()])],
]);

it('counts the days of a promotion in the timezone of the business', function (string $now, string $total) {
    app(UpdateSettings::class)->handle(null, RegionalSettings::class, ['timezone' => 'Australia/Sydney']);
    Promotion::factory()->forItem(test()->tyre)->create(['starts_on' => '2026-06-10', 'ends_on' => '2026-06-15']);
    $this->travelTo($now);

    expect(savedPrice([tyreLine('4')])[0])->toBe($total);
})->with([
    'last minute' => ['2026-06-15 13:59:59', '300.0000'],
    'over' => ['2026-06-15 14:00:00', '400.0000'],
]);

it('leaves a discount entered by hand and a line written by hand alone', function () {
    Promotion::factory()->create();

    expect(savedPrice([
        tyreLine('4', ['discount_type' => 'percent', 'discount_value' => '0']),
        tyreLine('4', ['discount_type' => 'amount', 'discount_value' => '5']),
        tyreLine('4', ['catalogue_item_id' => null]),
    ]))->toBe(['1195.0000', [null, null, null], null]);
});

it('gives a first order the better of its percentage and the promotions on the lines', function (string $percent, array $expected) {
    Promotion::factory()->create();
    Promotion::factory()->firstOrder($percent)->create();

    expect(savedPrice([tyreLine('4')]))->toBe($expected);
})->with([
    'lines are better' => ['20', ['300.0000', ['Buy 4, pay for 3'], null]],
    'percentage is better' => ['30', ['280.0000', [null], 'New customer']],
]);

it('knows a first order', function (Closure $history, bool $isFirst) {
    Promotion::factory()->firstOrder('10')->create();
    $history($this->quote);

    expect(savedPrice([tyreLine('1')])[0])->toBe($isFirst ? '90.0000' : '100.0000');
})->with([
    'nothing before' => [fn () => null, true],
    'an open and a lost deal' => [function (Quote $quote) {
        Deal::factory()->create(['contact_id' => $quote->contact_id]);
        Deal::factory()->lost()->create(['contact_id' => $quote->contact_id]);
    }, true],
    'a deal somebody else won' => [fn () => Deal::factory()->won()->create(['contact_id' => Contact::factory()]), true],
    'an accepted quote on the same deal' => [fn (Quote $quote) => Quote::factory()->accepted()->create(['deal_id' => $quote->deal_id, 'contact_id' => $quote->contact_id]), true],
    'a won deal' => [fn (Quote $quote) => Deal::factory()->won()->create(['contact_id' => $quote->contact_id]), false],
    'an accepted quote' => [fn (Quote $quote) => Quote::factory()->forDeal(Deal::factory()->create(['contact_id' => $quote->contact_id]))->accepted()->create(), false],
]);

it('shows the promotion instead of a discount to edit, and works it out anew', function () {
    $promotion = Promotion::factory()->create();
    savedPrice([tyreLine('4')]);
    $line = $this->get(route('quotes.edit', $this->quote))->inertiaProps('quote.lines.0');

    expect($line)->toMatchArray(['discountType' => null, 'discountValue' => null, 'discount' => '100.0000', 'promotion' => 'Buy 4, pay for 3']);

    $promotion->update(['is_active' => false]);
    expect(savedPrice([tyreLine('4', ['id' => $line['id']])]))->toBe(['400.0000', [null], null]);
});

it('gives no promotions to a quote that takes none, and remembers that', function () {
    Promotion::factory()->create();
    Promotion::factory()->firstOrder('10')->create();

    expect(savedPrice([tyreLine('4')], ['applies_promotions' => false]))->toBe(['400.0000', [null], null])
        ->and(savedPrice([tyreLine('4')]))->toBe(['400.0000', [null], null])
        ->and($this->get(route('quotes.edit', $this->quote))->inertiaProps('quote.appliesPromotions'))->toBeFalse()
        ->and(savedPrice([tyreLine('4')], ['applies_promotions' => true])[0])->toBe('300.0000');
});

it('sends no quote with a promotion that is over', function (Closure $end) {
    $promotion = Promotion::factory()->firstOrder('10')->create();
    savedPrice([tyreLine('1')]);
    $end($promotion, $this->quote);

    $this->post(route('quotes.send', $this->quote))->assertSessionHasErrors('quote');
    expect($this->quote->refresh()->status)->toBe(QuoteStatus::Draft);

    expect(savedPrice([tyreLine('1')])[0])->toBe('100.0000');
    $this->post(route('quotes.send', $this->quote))->assertSessionHasNoErrors();
    expect($this->quote->refresh()->status)->toBe(QuoteStatus::Sent);
})->with([
    'ended' => [fn (Promotion $promotion) => $promotion->update(['ends_on' => now()->subDay()->toDateString()])],
    'no first order any more' => [fn (Promotion $promotion, Quote $quote) => Deal::factory()->won()->create(['contact_id' => $quote->contact_id])],
]);

it('keeps the price of a sent quote for the customer, its new version and the invoice', function () {
    $promotion = Promotion::factory()->create();
    savedPrice([tyreLine('4')]);
    $this->post(route('quotes.send', $this->quote))->assertSessionHasNoErrors();
    $promotion->update(['is_active' => false, 'name' => 'Changed']);

    $this->post(route('quotes.revise', $this->quote))->assertSessionHasNoErrors();
    $revision = Quote::query()->where('revised_from_id', $this->quote->id)->sole();
    expect($revision->total->storageValue())->toBe('300.0000')
        ->and($revision->lines()->sole()->promotion_name)->toBe('Buy 4, pay for 3');

    $link = MoneyFixtures::link($this->quote);
    auth()->logout();
    expect($this->get('/p/'.$link->token)->assertOk()->inertiaProps('quote.lines.0'))->toMatchArray(['promotion' => 'Buy 4, pay for 3']);

    $this->quote->update(['status' => QuoteStatus::Accepted, 'accepted_at' => now()]);
    $accepted = app(AcceptedQuoteForDeal::class)->find($this->quote->deal_id);
    expect($accepted->lines[0]->discount->value)->toBe('100.0000')->and($accepted->totals->total->storageValue())->toBe('300.0000');
});

it('keeps the price of a promotion on the invoice of a company, and counts it once in its credit and stock', function (Closure $promotion, string $total, string $tax) {
    $this->travelTo('2026-06-15 12:00:00');
    $promotion();
    $company = Company::factory()->create(['name' => 'Dummy Fleet', 'payment_due_days' => 30, 'credit_limit' => '1000']);
    $deal = Deal::factory()->for(Contact::factory()->create(['company_id' => $company->id]))->create();
    $this->quote = Quote::factory()->forDeal($deal)->create();
    $this->tyre->update(['stock_quantity' => '10']);

    expect(savedPrice([tyreLine('4', ['unit_price' => '110.01'])])[0])->toBe($total);

    $this->quote->update(['status' => QuoteStatus::Accepted, 'accepted_at' => now()]);
    Promotion::query()->update(['is_active' => false]);
    $this->post(route('invoices.store', $deal))->assertSessionHasNoErrors();
    $invoice = Invoice::query()->sole();
    $this->post(route('invoices.issue', $invoice))->assertSessionHasNoErrors();

    expect($invoice->refresh())
        ->total->storageValue()->toBe($total)
        ->tax_total->storageValue()->toBe($tax)
        ->company_id->toBe($company->id)
        ->due_date->toStartWith('2026-07-15')
        ->and($invoice->customer['display_name'])->toBe('Dummy Fleet')
        ->and($invoice->lines->sole()->total->storageValue())->toBe($total)
        ->and(app(CompanyCredit::class)->totals($company))->toMatchArray(['outstanding' => $total, 'isOverLimit' => false])
        ->and($this->tyre->refresh()->stock_quantity)->toBe('6.0000');
})->with([
    'on the line' => [fn () => Promotion::factory()->create(), '330.0300', '30.0000'],
    'a first order' => [fn () => Promotion::factory()->firstOrder('10')->create(), '396.0400', '36.0000'],
]);
