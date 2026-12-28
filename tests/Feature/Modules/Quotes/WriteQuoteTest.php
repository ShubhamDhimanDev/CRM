<?php

use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Data\Settings\TaxSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\TaxRounding;
use App\Modules\Platform\Models\Setting;
use App\Modules\Quotes\Data\Settings\QuoteDefaultsSettings;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Quotes\Models\QuoteLine;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

beforeEach(function () {
    MoneyFixtures::business();
    $this->user = MoneyFixtures::user(DefaultRole::Admin);
});

it('writes a draft with the next number and the settings of the moment', function () {
    Setting::factory()->forGroup(QuoteDefaultsSettings::class, ['intro' => 'Thank you.', 'terms' => 'Valid as long as stock lasts.'])->create();
    $deal = Deal::factory()->ownedBy($this->user)->create();

    $this->actingAs($this->user)->post(route('quotes.store', $deal))->assertRedirect();
    $this->post(route('quotes.store', $deal));

    [$first, $second] = Quote::query()->orderBy('id')->get()->all();

    expect([$first->number, $second->number])->toBe(['Q-00001', 'Q-00002'])
        ->and($first)
        ->status->toBe(QuoteStatus::Draft)
        ->contact_id->toBe($deal->contact_id)
        ->owner_id->toBe($this->user->id)
        ->created_by->toBe($this->user->id)
        ->currency->toBe('AUD')
        ->prices_include_tax->toBeTrue()
        ->tax_rounding->toBe(TaxRounding::PerDocument)
        ->intro->toBe('Thank you.')
        ->terms->toBe('Valid as long as stock lasts.');
});

it('writes no quote on a deal that is closed', function (string $state) {
    $deal = Deal::factory()->{$state}()->create();

    $this->actingAs($this->user)->post(route('quotes.store', $deal))->assertSessionHasErrors('deal');

    expect(Quote::query()->count())->toBe(0);
})->with(['won', 'lost']);

it('writes no quote while the install has no currency', function () {
    Setting::query()->delete();

    $this->actingAs($this->user)->post(route('quotes.store', Deal::factory()->create()))->assertSessionHasErrors('currency');
});

it('saves the lines with the totals the preview showed', function () {
    $quote = Quote::factory()->create();
    $item = CatalogueItem::factory()->priced('99.0000', '40.0000')->create();
    $form = [
        'title' => ' Four tyres ',
        'discount_type' => 'percent',
        'discount_value' => '5',
        'lines' => [
            MoneyFixtures::line(['catalogue_item_id' => $item->id, 'quantity' => '4', 'unit_price' => '99.95']),
            MoneyFixtures::line(['description' => 'Fitting', 'unit_price' => '30', 'tax_rate_key' => 'exempt', 'discount_type' => 'amount', 'discount_value' => '5']),
        ],
    ];

    $preview = $this->actingAs($this->user)->postJson(route('quotes.calculate'), [...$form, 'quote_id' => $quote->id])->assertOk()->json('totals');
    expect(QuoteLine::query()->count())->toBe(0);
    $this->put(route('quotes.update', $quote), $form)->assertRedirect(route('quotes.edit', $quote))->assertSessionHasNoErrors();

    // 399.80 + 25.00 = 424.80, less 5% = 403.56; GST is one eleventh of 379.81.
    expect($quote->refresh())
        ->title->toBe('Four tyres')
        ->subtotal->storageValue()->toBe('429.8000')
        ->discount_total->storageValue()->toBe('26.2400')
        ->total->storageValue()->toBe('403.5600')
        ->tax_total->storageValue()->toBe('34.5300')
        ->net_total->storageValue()->toBe('369.0300')
        ->and(array_intersect_key($preview, array_flip(['subtotal', 'discountTotal', 'netTotal', 'taxTotal', 'total'])))->toBe([
            'subtotal' => '429.8000', 'discountTotal' => '26.2400', 'netTotal' => '369.0300', 'taxTotal' => '34.5300', 'total' => '403.5600',
        ])
        ->and($quote->lines->map(fn (QuoteLine $line): array => [$line->description, $line->tax_name, $line->cost_price?->storageValue()])->all())
        ->toBe([['Tyre', 'GST', '40.0000'], ['Fitting', 'No tax', null]]);
});

it('keeps, moves, adds and removes lines', function () {
    $quote = MoneyFixtures::quote();
    $kept = $quote->lines()->sole();
    $removed = QuoteLine::factory()->create(['quote_id' => $quote->id, 'position' => 1]);

    $this->actingAs($this->user)->put(route('quotes.update', $quote), ['lines' => [
        MoneyFixtures::line(['description' => 'New']),
        MoneyFixtures::line(['id' => $kept->id, 'description' => 'Kept']),
    ]])->assertSessionHasNoErrors();

    expect($quote->lines()->pluck('description')->all())->toBe(['New', 'Kept'])
        ->and($quote->lines()->pluck('id')->all())->toContain($kept->id)->not->toContain($removed->id);
});

it('refuses a line that belongs to another quote', function () {
    $quote = MoneyFixtures::quote();
    $foreign = MoneyFixtures::quote()->lines()->sole();

    $this->actingAs($this->user)
        ->put(route('quotes.update', $quote), ['lines' => [MoneyFixtures::line(['id' => $foreign->id, 'description' => 'Taken'])]])
        ->assertSessionHasErrors('quote');

    expect($foreign->refresh()->quote_id)->not->toBe($quote->id)
        ->and($foreign->description)->not->toBe('Taken')
        ->and($quote->lines()->count())->toBe(1);
});

it('refuses a wrong line at its field', function (array $values, string $field) {
    CatalogueItem::factory()->archived()->create(['id' => 901]);
    CatalogueItem::factory()->inactive()->create(['id' => 902]);
    $quote = Quote::factory()->create();

    $this->actingAs($this->user)
        ->put(route('quotes.update', $quote), ['lines' => [MoneyFixtures::line(), MoneyFixtures::line($values)]])
        ->assertSessionHasErrors("lines.1.{$field}");

    expect($quote->lines()->count())->toBe(0);
})->with([
    'no description' => [['description' => ' '], 'description'],
    'no quantity' => [['quantity' => null], 'quantity'],
    'price in words' => [['unit_price' => 'ten'], 'unit_price'],
    'unknown tax rate' => [['tax_rate_key' => 'vat'], 'tax_rate_key'],
    'archived tax rate' => [['tax_rate_key' => 'old'], 'tax_rate_key'],
    'archived item' => [['catalogue_item_id' => 901], 'catalogue_item_id'],
    'item that is off' => [['catalogue_item_id' => 902], 'catalogue_item_id'],
    'item that never was' => [['catalogue_item_id' => 999], 'catalogue_item_id'],
]);

it('keeps an item and a rate that were archived after the line was written', function () {
    $item = CatalogueItem::factory()->archived()->create();
    $quote = Quote::factory()->create();
    $line = QuoteLine::factory()->create(['quote_id' => $quote->id, 'catalogue_item_id' => $item->id, 'tax_rate_key' => 'old', 'cost_price' => '12.0000']);

    $this->actingAs($this->user)
        ->put(route('quotes.update', $quote), ['lines' => [MoneyFixtures::line(['id' => $line->id, 'catalogue_item_id' => $item->id, 'tax_rate_key' => 'old', 'unit_price' => '112.50'])]])
        ->assertSessionHasNoErrors();

    expect($line->refresh())->tax_percent->toBe('12.5000')->tax->storageValue()->toBe('12.5000')->cost_price->storageValue()->toBe('12.0000');
});

it('changes only a draft', function (string $state) {
    $quote = Quote::factory()->{$state}()->totalling('100.0000')->create();

    $this->actingAs($this->user)
        ->put(route('quotes.update', $quote), ['title' => 'Changed', 'lines' => []])
        ->assertSessionHasErrors('quote');
    $this->get(route('quotes.edit', $quote))->assertRedirect(route('quotes.show', $quote));

    expect($quote->refresh())->title->toBeNull()->total->storageValue()->toBe('100.0000');
})->with(['sent', 'accepted', 'cancelled']);

it('keeps the tax basis of the quote when the setting changes', function () {
    $quote = Quote::factory()->create();
    Setting::query()->where('group', TaxSettings::group())->sole()->update(['payload->prices_include_tax' => false]);

    $this->actingAs($this->user)->put(route('quotes.update', $quote), ['lines' => [MoneyFixtures::line()]]);

    expect($quote->refresh()->total->storageValue())->toBe('110.0000');
});

it('makes one new version of a sent quote at a time', function () {
    $quote = MoneyFixtures::quote(Deal::factory()->create());
    $quote->update(['status' => QuoteStatus::Sent, 'valid_until' => now()->addDays(5)->toDateString(), 'sent_at' => now(), 'title' => 'Tyres']);

    $this->actingAs($this->user)->post(route('quotes.revise', $quote))->assertSessionHasNoErrors();
    $revision = Quote::query()->where('revised_from_id', $quote->id)->sole();
    $this->post(route('quotes.revise', $quote))->assertSessionHasErrors('quote');

    expect($revision)
        ->status->toBe(QuoteStatus::Draft)
        ->title->toBe('Tyres')
        ->total->storageValue()->toBe('100.0000')
        ->sent_at->toBeNull()
        ->valid_until->toBeNull()
        ->and($revision->number)->not->toBe($quote->number)
        ->and($revision->lines()->sole()->cost_price->storageValue())->toBe('37.1300')
        ->and($quote->refresh()->status)->toBe(QuoteStatus::Sent)
        ->and(Quote::query()->count())->toBe(2);

    $this->post(route('quotes.cancel', $revision))->assertSessionHasNoErrors();
    $this->post(route('quotes.revise', $quote))->assertSessionHasNoErrors();
    expect(Quote::query()->count())->toBe(3);
});

it('makes a new version of nothing but a sent quote', function (string $state) {
    $quote = Quote::factory()->{$state}()->create();

    $this->actingAs($this->user)->post(route('quotes.revise', $quote))->assertSessionHasErrors('quote');

    expect(Quote::query()->count())->toBe(1);
})->with(['accepted', 'cancelled']);

it('cancels a sent quote and ends its link', function () {
    $quote = Quote::factory()->sent()->create();
    $link = MoneyFixtures::link($quote);

    $this->actingAs($this->user)->post(route('quotes.cancel', $quote))->assertSessionHasNoErrors();

    expect($quote->refresh()->status)->toBe(QuoteStatus::Cancelled)
        ->and($link->refresh()->revoked_at)->not->toBeNull();
    $this->post(route('quotes.cancel', $quote))->assertSessionHasErrors('quote');
});

it('shows a sent quote as expired from the day after its last day in the install timezone', function (string $now, string $state) {
    Setting::query()->delete();
    MoneyFixtures::business(timezone: 'Australia/Sydney');
    $quote = Quote::factory()->sent()->create(['valid_until' => '2026-06-15']);
    $this->travelTo($now);

    $this->actingAs($this->user)->get(route('quotes.show', $quote))
        ->assertInertia(fn (Assert $page) => $page->where('quote.status', $state));
    $this->get(route('quotes.index', ['filters' => [['filter' => 'status', 'operator' => 'is_any_of', 'value' => [$state]]]]))
        ->assertInertia(fn (Assert $page) => $page->has('rows.data', 1)->where('rows.data.0.id', $quote->id));
})->with([
    'last minute of the day' => ['2026-06-15 13:59:59', 'sent'],
    'first minute of the next' => ['2026-06-15 14:00:00', 'expired'],
]);
