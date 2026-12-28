<?php

use App\Modules\Billing\Models\Invoice;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Data\Settings\TaxSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\TaxRounding;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Setting;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

beforeEach(function () {
    MoneyFixtures::business();
    $this->deal = Deal::factory()->create();
    $this->quote = Quote::factory()->forDeal($this->deal)->sent()->totalling('110.0000')->create(['net_total' => '100.0000', 'tax_total' => '10.0000']);
    $this->link = MoneyFixtures::link($this->quote);
});

/**
 * @return array<string, string>
 */
function acceptance(string $name = 'Pat Customer'): array
{
    return ['name' => $name, 'confirmed' => '1'];
}

it('accepts with the name, address and browser of the customer', function () {
    $this->freezeSecond();

    $this->withHeader('User-Agent', 'Test browser')
        ->post(route('quotes.public.accept', $this->link->token), acceptance(' Pat Customer '))
        ->assertRedirect($this->link->url());

    expect($this->quote->refresh())
        ->status->toBe(QuoteStatus::Accepted)
        ->accepted_name->toBe('Pat Customer')
        ->accepted_ip->toBe('127.0.0.1')
        ->accepted_user_agent->toBe('Test browser')
        ->and($this->quote->accepted_at->equalTo(now()))->toBeTrue()
        ->and($this->deal->refresh()->value->storageValue())->toBe('110.0000')
        ->and(AuditLog::query()->where('event', 'quotes.quote.accepted')->sole()->actor_label)->toBe('Pat Customer');

    $this->get($this->link->url())->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('quote.state', 'accepted')->where('quote.accepted.name', 'Pat Customer'));
});

it('sets the deal value without tax when prices do not include it', function () {
    $this->quote->update(['prices_include_tax' => false]);

    $this->post(route('quotes.public.accept', $this->link->token), acceptance());

    expect($this->deal->refresh()->value->storageValue())->toBe('100.0000');
});

it('keeps the first acceptance when it is sent twice', function () {
    $this->post(route('quotes.public.accept', $this->link->token), acceptance());
    $this->travel(1)->hours();
    $this->post(route('quotes.public.accept', $this->link->token), acceptance('Somebody Else'))->assertSessionHasNoErrors();

    expect($this->quote->refresh()->accepted_name)->toBe('Pat Customer')
        ->and(AuditLog::query()->where('event', 'quotes.quote.accepted')->count())->toBe(1);
});

it('replaces the other quotes of the deal, so that only one can be accepted', function () {
    $other = Quote::factory()->forDeal($this->deal)->sent()->totalling('90.0000')->create();
    $draft = Quote::factory()->forDeal($this->deal)->create();
    $elsewhere = Quote::factory()->sent()->create();
    $otherLink = MoneyFixtures::link($other);

    $this->post(route('quotes.public.accept', $this->link->token), acceptance());
    $this->post(route('quotes.public.accept', $otherLink->token), acceptance('Too Late'))->assertRedirect($otherLink->url());

    expect($this->quote->refresh()->status)->toBe(QuoteStatus::Accepted)
        ->and($other->refresh())->status->toBe(QuoteStatus::Superseded)->accepted_name->toBeNull()
        ->and($draft->refresh()->status)->toBe(QuoteStatus::Superseded)
        ->and($elsewhere->refresh()->status)->toBe(QuoteStatus::Sent)
        ->and($this->deal->refresh()->value->storageValue())->toBe('110.0000');
    $this->get($otherLink->url())->assertGone()
        ->assertInertia(fn (Assert $page) => $page->where('reason', "Quote {$other->number} was replaced by another quote."));
});

it('asks for a name and the confirmation', function (array $form, string $field) {
    $this->post(route('quotes.public.accept', $this->link->token), $form)->assertRedirect($this->link->url())->assertSessionHasErrors($field);

    expect($this->quote->refresh()->status)->toBe(QuoteStatus::Sent);
})->with([
    'no name' => [['name' => ' ', 'confirmed' => '1'], 'name'],
    'name too long' => [['name' => str_repeat('a', 256), 'confirmed' => '1'], 'name'],
    'not confirmed' => [['name' => 'Pat'], 'confirmed'],
]);

it('does not let staff accept for the customer', function () {
    $this->actingAs(MoneyFixtures::user(DefaultRole::Admin))
        ->post(route('quotes.public.accept', $this->link->token), acceptance())
        ->assertSessionHasErrors('quote');

    expect($this->quote->refresh()->status)->toBe(QuoteStatus::Sent);
});

it('refuses a quote that is past its last day', function () {
    $this->quote->update(['valid_until' => now()->subDay()->toDateString()]);

    $this->post(route('quotes.public.accept', $this->link->token), acceptance())->assertSessionHasErrors('quote');

    expect($this->quote->refresh())->status->toBe(QuoteStatus::Sent)->accepted_name->toBeNull();
});

it('records an acceptance on a closed deal without changing its value', function () {
    $this->deal = Deal::factory()->won()->withValue('80.0000')->create();
    $this->quote->update(['deal_id' => $this->deal->id]);

    $this->post(route('quotes.public.accept', $this->link->token), acceptance());

    expect($this->quote->refresh()->status)->toBe(QuoteStatus::Accepted)
        ->and($this->deal->refresh()->value->storageValue())->toBe('80.0000');
});

it('tells the owner of the quote and no other agent', function () {
    $owner = MoneyFixtures::user(DefaultRole::Agent);
    $stranger = MoneyFixtures::user(DefaultRole::Agent);
    $this->quote->update(['owner_id' => $owner->id]);

    $this->post(route('quotes.public.accept', $this->link->token), acceptance());

    expect($owner->notifications()->count())->toBe(1)
        ->and($stranger->notifications()->count())->toBe(0);
});

it('shows the customer nothing internal', function () {
    $quote = MoneyFixtures::quote($this->deal);
    $quote->update(['status' => QuoteStatus::Sent, 'valid_until' => now()->addDay()->toDateString()]);
    $response = $this->get(MoneyFixtures::link($quote)->url())->assertOk();
    $page = json_encode($response->inertiaPage()['props']['quote']);

    expect($page)->not->toContain('37.13')->not->toContain('cost')->not->toContain('"id"')->not->toContain('owner')->not->toContain('margin');
});

it('gives the invoice the same amounts to the cent', function (bool $pricesIncludeTax, string $rounding, string $currency) {
    Setting::query()->delete();
    MoneyFixtures::business($currency, pricesIncludeTax: $pricesIncludeTax, rounding: TaxRounding::from($rounding));
    $user = MoneyFixtures::user(DefaultRole::Admin);
    $deal = Deal::factory()->create();
    $this->actingAs($user)->post(route('quotes.store', $deal));
    $quote = Quote::query()->where('deal_id', $deal->id)->sole();
    $this->put(route('quotes.update', $quote), [
        'discount_type' => 'percent', 'discount_value' => '7.5',
        'lines' => [
            MoneyFixtures::line(['quantity' => '3', 'unit_price' => '33.335']),
            MoneyFixtures::line(['quantity' => '0.75', 'unit_price' => '19.999', 'discount_type' => 'percent', 'discount_value' => '3.3']),
            MoneyFixtures::line(['quantity' => '7', 'unit_price' => '1.0101', 'tax_rate_key' => 'exempt']),
        ],
    ])->assertSessionHasNoErrors();
    $quote->refresh()->update(['status' => QuoteStatus::Accepted, 'accepted_at' => now()]);
    // Settings that changed since must not reach the invoice.
    Setting::query()->where('group', TaxSettings::group())->sole()->update(['payload->prices_include_tax' => ! $pricesIncludeTax]);

    $this->post(route('invoices.store', $deal))->assertSessionHasNoErrors();

    $invoice = Invoice::query()->sole();
    $amounts = ['subtotal', 'discount_total', 'net_total', 'tax_total', 'total', 'prices_include_tax', 'tax_rounding', 'discount_type', 'discount_value', 'currency'];
    $lineAmounts = ['description', 'quantity', 'unit_price', 'discount_type', 'discount_value', 'tax_rate_key', 'tax_name', 'tax_percent', 'subtotal', 'discount', 'document_discount_share', 'net', 'tax', 'total', 'cost_price'];
    $raw = fn ($record, array $keys): array => array_map(strval(...), array_intersect_key($record->getRawOriginal(), array_flip($keys)));

    expect($raw($invoice, $amounts))->toEqual($raw($quote->refresh(), $amounts))
        ->and($invoice->lines->map(fn ($line): array => $raw($line, $lineAmounts))->all())->toEqual($quote->lines->map(fn ($line): array => $raw($line, $lineAmounts))->all())
        ->and($invoice->balance_due->equals($quote->total))->toBeTrue()
        ->and($invoice->quote_id)->toBe($quote->id);

    // Saving the draft unchanged calculates the same amounts once more.
    $before = $invoice->total->storageValue();
    $this->put(route('invoices.update', $invoice), [
        'discount_type' => 'percent', 'discount_value' => '7.5',
        'lines' => $invoice->lines->map(fn ($line): array => ['id' => $line->id, 'description' => $line->description, 'quantity' => $line->quantity, 'unit_price' => $line->unit_price->storageValue(), 'tax_rate_key' => $line->tax_rate_key, 'discount_type' => $line->discount_type?->value, 'discount_value' => $line->discount_value])->all(),
    ])->assertSessionHasNoErrors();
    expect($invoice->refresh()->total->storageValue())->toBe($before);
})->with(['tax included' => true, 'tax added' => false])->with(['per_line', 'per_document'])->with(['JPY', 'AUD', 'KWD']);
