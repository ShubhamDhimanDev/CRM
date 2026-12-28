<?php

use App\Modules\Catalogue\Actions\FinishPriceChange;
use App\Modules\Catalogue\Enums\PriceChangeStatus;
use App\Modules\Catalogue\Jobs\RunPriceChange;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Models\CataloguePriceChange;
use App\Modules\Catalogue\Queries\PriceChangeItems;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Contracts\ListRegistry;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

beforeEach(function () {
    MoneyFixtures::business();
    $this->admin = MoneyFixtures::user(DefaultRole::Admin);
    $this->actingAs($this->admin);
});

/**
 * @param  array<string, mixed>  $values
 * @return array<string, mixed>
 */
function priceForm(array $values = []): array
{
    return ['filters' => [], 'search' => '', 'target' => 'sell', 'operation' => 'percent', 'value' => '10', 'previous_change_id' => null, ...$values];
}

/**
 * @return array<string, string|null>
 */
function sellPrices(): array
{
    return CatalogueItem::query()->orderBy('name')->get()->mapWithKeys(fn (CatalogueItem $item): array => [$item->name => $item->sell_price->storageValue()])->all();
}

it('changes the prices the preview showed, and only those', function (array $form, array $expected, int $kept) {
    CatalogueItem::factory()->priced('9.9900')->create(['name' => 'A', 'type' => 'service']);
    CatalogueItem::factory()->priced('100.0000')->create(['name' => 'B']);
    CatalogueItem::factory()->priced('2.0000')->create(['name' => 'C']);

    $preview = $this->postJson(route('catalogue.price-changes.preview'), priceForm($form))->assertOk();
    expect(sellPrices())->toBe(['A' => '9.9900', 'B' => '100.0000', 'C' => '2.0000']);

    $this->post(route('catalogue.price-changes.store'), priceForm([...$form, 'previous_change_id' => $preview->json('previousChangeId')]))->assertSessionHasNoErrors();

    $shown = array_column(array_map(fn (array $change): array => ['name' => $change['name'], 'price' => $change['newPrice'] ?? $change['price']], $preview->json('changes')), 'price', 'name');
    expect(sellPrices())->toBe($expected)
        ->and(array_intersect_key($expected, $shown))->toBe($shown)
        ->and($preview->json('keptCount'))->toBe($kept)
        ->and(CataloguePriceChange::query()->sole()->status)->toBe(PriceChangeStatus::Completed);
})->with([
    'up by a percentage, to whole cents' => [['value' => '7.5'], ['A' => '10.7400', 'B' => '107.5000', 'C' => '2.1500'], 0],
    'down by an amount, never below zero' => [['operation' => 'amount', 'value' => '-2.50'], ['A' => '7.4900', 'B' => '97.5000', 'C' => '2.0000'], 1],
    'to a fixed price' => [['operation' => 'set', 'value' => '19.95'], ['A' => '19.9500', 'B' => '19.9500', 'C' => '19.9500'], 0],
    'only what the list shows' => [['filters' => [['filter' => 'type', 'operator' => 'is_any_of', 'value' => ['service']]]], ['A' => '10.9900', 'B' => '100.0000', 'C' => '2.0000'], 0],
]);

it('refuses a change that cannot be right', function (array $form, string $field) {
    CatalogueItem::factory()->create();

    $this->post(route('catalogue.price-changes.store'), priceForm($form))->assertSessionHasErrors($field);

    expect(CataloguePriceChange::query()->count())->toBe(0);
})->with([
    'no percentage' => [['value' => '0'], 'value'],
    'everything for free' => [['value' => '-100'], 'value'],
    'above the limit' => [['value' => '1000.1'], 'value'],
    'part of a cent' => [['operation' => 'amount', 'value' => '0.005'], 'value'],
    'below zero' => [['operation' => 'set', 'value' => '-1'], 'value'],
    'unknown filter' => [['filters' => [['filter' => 'colour', 'operator' => 'is_any_of', 'value' => ['red']]]], 'filters.0.filter'],
    'nothing in the list' => [['search' => 'nosuchitem'], 'filters'],
    'filters left out' => [['filters' => null], 'filters'],
]);

it('raises no price twice when the button is pressed twice', function () {
    CatalogueItem::factory()->priced('100.0000')->create(['name' => 'A']);

    $this->post(route('catalogue.price-changes.store'), priceForm())->assertSessionHasNoErrors();
    $this->post(route('catalogue.price-changes.store'), priceForm())->assertSessionHasErrors('price_change');

    expect(sellPrices())->toBe(['A' => '110.0000']);
});

it('starts no change while another one runs', function () {
    CatalogueItem::factory()->create();
    $running = CataloguePriceChange::factory()->create();

    $this->post(route('catalogue.price-changes.store'), priceForm(['previous_change_id' => $running->id]))->assertSessionHasErrors('price_change');
    $this->postJson(route('catalogue.price-changes.preview'), priceForm())->assertJsonValidationErrorFor('price_change');
    $this->post(route('catalogue.price-changes.resume', $running))->assertSessionHasErrors('price_change');
});

it('goes on after a stop without changing an item twice', function () {
    [$done, $left] = CatalogueItem::factory()->count(2)->priced('100.0000')->create()->all();
    $change = CataloguePriceChange::factory()->create([
        'value' => '10', 'status' => PriceChangeStatus::Failed, 'processed_until_id' => $done->id,
        'total_count' => 2, 'processed_count' => 1, 'item_count' => 1, 'started_by' => $this->admin->id,
    ]);

    $this->post(route('catalogue.price-changes.resume', $change))->assertSessionHasNoErrors();
    // A second job of the same change, as after a retry.
    (new RunPriceChange($change->id))->handle(app(PriceChangeItems::class), app(ListRegistry::class), app(RecordAudit::class), app(FinishPriceChange::class));

    expect($done->refresh()->sell_price->storageValue())->toBe('100.0000')
        ->and($left->refresh()->sell_price->storageValue())->toBe('110.0000')
        ->and($change->refresh())->status->toBe(PriceChangeStatus::Completed)->processed_count->toBe(2)->item_count->toBe(2);
});

it('writes who changed each price', function () {
    $item = CatalogueItem::factory()->priced('100.0000')->create();

    $this->post(route('catalogue.price-changes.store'), priceForm());

    $entry = AuditLog::query()->where('event', 'catalogue.item.updated')->sole();
    expect($entry)->actor_id->toBe($this->admin->id)->subject_id->toEqual($item->id)
        ->and($entry->diff)->toMatchArray(['before' => ['sell_price' => '100.0000'], 'after' => ['sell_price' => '110.0000']])
        ->and(AuditLog::query()->where('event', 'catalogue.items.repriced')->count())->toBe(1);
});

it('stops when the user lost the permission before the worker started', function () {
    $item = CatalogueItem::factory()->priced('100.0000')->create();
    Queue::fake([RunPriceChange::class]);
    $this->post(route('catalogue.price-changes.store'), priceForm());
    $this->admin->syncRoles([]);

    Queue::pushed(RunPriceChange::class)->sole()->handle(app(PriceChangeItems::class), app(ListRegistry::class), app(RecordAudit::class), app(FinishPriceChange::class));

    expect(CataloguePriceChange::query()->sole()->status)->toBe(PriceChangeStatus::Failed)
        ->and($item->refresh()->sell_price->storageValue())->toBe('100.0000');
});

it('keeps cost prices from who may not see them', function () {
    CatalogueItem::factory()->priced('100.0000', '37.1300')->create();
    CataloguePriceChange::factory()->completed()->create(['target' => 'cost', 'operation' => 'set', 'value' => '37.1300']);
    $this->actingAs(userWithPermissions([CatalogueItem::VIEW_PERMISSION, CatalogueItem::UPDATE_PERMISSION]));

    $this->postJson(route('catalogue.price-changes.preview'), priceForm(['target' => 'cost']))->assertJsonValidationErrorFor('target');
    $this->post(route('catalogue.price-changes.store'), priceForm(['target' => 'cost']))->assertSessionHasErrors('target');

    expect($this->get(route('catalogue.items.index'))->inertiaProps('priceChange.value'))->toBeNull();
});
