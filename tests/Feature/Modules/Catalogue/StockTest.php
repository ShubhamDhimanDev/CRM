<?php

use App\Modules\Billing\Models\InvoiceLine;
use App\Modules\Catalogue\Actions\MoveStockForDocument;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Models\StockMovement;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Quotes\Models\QuoteLine;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

beforeEach(function () {
    MoneyFixtures::business();
    $this->user = MoneyFixtures::user(DefaultRole::Admin);
    $this->actingAs($this->user);
});

/**
 * The movements of an item as kind, change and quantity on hand after it.
 *
 * @return list<array{string, string, string}>
 */
function stockMovements(CatalogueItem $item): array
{
    return StockMovement::query()->where('catalogue_item_id', $item->id)->orderBy('id')->get()
        ->map(fn (StockMovement $movement): array => [$movement->kind->value, $movement->quantity, $movement->balance])->all();
}

it('keeps the quantity on hand with every change on record', function () {
    $item = CatalogueItem::factory()->create();
    $change = fn (array $values) => $this->post(route('catalogue.items.stock', $item), $values)->assertRedirect(route('catalogue.items.show', $item))->assertSessionHasNoErrors();

    $change(['kind' => 'count', 'quantity' => '10', 'low_at' => '4']);
    $change(['kind' => 'received', 'quantity' => '2.5', 'note' => ' Delivery ']);
    $change(['kind' => 'removed', 'quantity' => '9']);
    $change(['kind' => 'count', 'quantity' => '3']);

    expect($item->refresh())->stock_quantity->toBe('3.0000')->stock_low_at->toBe('4.0000')
        ->and(stockMovements($item))->toBe([['count', '10.0000', '10.0000'], ['received', '2.5000', '12.5000'], ['removed', '-9.0000', '3.5000'], ['count', '-0.5000', '3.0000']]);

    $props = $this->get(route('catalogue.items.show', $item))->assertOk();
    expect($props->inertiaProps('item.stock'))->toBe(['onHand' => '3.0000', 'level' => 'low'])
        ->and($props->inertiaProps('stockHistory.2'))->toMatchArray(['label' => 'Received', 'note' => 'Delivery', 'createdBy' => $this->user->name]);

    $this->post(route('catalogue.items.stock.stop', $item))->assertSessionHasNoErrors();
    expect($item->refresh())->stock_quantity->toBeNull()->stock_low_at->toBeNull()->and(stockMovements($item))->toHaveCount(4);
});

it('refuses a change of stock that cannot be right', function (array $values, string $field, ?string $onHand = '5.0000', string $type = 'product') {
    $item = CatalogueItem::factory()->create(['stock_quantity' => $onHand, 'type' => $type]);

    $this->post(route('catalogue.items.stock', $item), $values)->assertSessionHasErrors($field);

    expect($item->refresh()->stock_quantity)->toBe($onHand)->and(stockMovements($item))->toBe([]);
})->with([
    'below zero' => [['kind' => 'count', 'quantity' => '-1'], 'quantity'],
    'in words' => [['kind' => 'count', 'quantity' => 'ten'], 'quantity'],
    'nothing received' => [['kind' => 'received', 'quantity' => '0'], 'quantity'],
    'more than there are' => [['kind' => 'removed', 'quantity' => '6'], 'quantity'],
    'more than fits' => [['kind' => 'received', 'quantity' => '99999999999'], 'quantity'],
    'a sale by hand' => [['kind' => 'sold', 'quantity' => '1'], 'kind'],
    'wrong warning level' => [['kind' => 'count', 'quantity' => '1', 'low_at' => 'x'], 'low_at'],
    'not counted yet' => [['kind' => 'received', 'quantity' => '1'], 'stock', null],
    'a service' => [['kind' => 'count', 'quantity' => '1'], 'stock', null, 'service'],
]);

it('keeps a product with stock from becoming a service', function () {
    $item = CatalogueItem::factory()->create(['stock_quantity' => '5']);

    $this->put(route('catalogue.items.update', $item), ['type' => 'service', 'name' => 'Fitting', 'sell_price' => '10', 'is_active' => true])->assertSessionHasErrors('type');
});

it('takes the products of an issued invoice off the stock once and puts them back when it is voided', function () {
    Storage::fake('local');
    Mail::fake();
    $counted = CatalogueItem::factory()->create(['stock_quantity' => '3']);
    $other = CatalogueItem::factory()->create();
    $invoice = MoneyFixtures::invoice();

    foreach ([[$counted, '2'], [$counted, '2.5'], [$other, '1']] as [$item, $quantity]) {
        InvoiceLine::factory()->create(['invoice_id' => $invoice->id, 'catalogue_item_id' => $item->id, 'quantity' => $quantity]);
    }

    $this->post(route('invoices.issue', $invoice))->assertSessionHasNoErrors();
    app(MoveStockForDocument::class)->take($invoice, [['itemId' => $counted->id, 'quantity' => '4.5000']], 'again', null);

    expect($counted->refresh()->stock_quantity)->toBe('-1.5000')
        ->and($other->refresh()->stock_quantity)->toBeNull()
        ->and(StockMovement::query()->sole())->note->toBe($invoice->refresh()->number)->created_by->toBe($this->user->id);

    $this->post(route('invoices.void', $invoice), ['reason' => 'Wrong customer'])->assertSessionHasNoErrors();
    app(MoveStockForDocument::class)->giveBack($invoice, 'again', null);

    expect($counted->refresh()->stock_quantity)->toBe('3.0000')
        ->and(stockMovements($counted))->toBe([['sold', '-4.5000', '-1.5000'], ['returned', '4.5000', '3.0000']]);
});

it('filters the list by stock level', function (string $level, array $names) {
    foreach (['Plenty' => ['9', '2'], 'No warning' => ['1', null], 'Few' => ['2', '2'], 'None' => ['0', '2'], 'Uncounted' => [null, null]] as $name => [$quantity, $lowAt]) {
        CatalogueItem::factory()->create(['name' => $name, 'stock_quantity' => $quantity, 'stock_low_at' => $lowAt]);
    }

    $rows = $this->get(route('catalogue.items.index', ['columns' => 'name,stock', 'sort' => 'stock', 'filters' => [['filter' => 'stock', 'operator' => 'is_any_of', 'value' => [$level]]]]))->assertOk()->inertiaProps('rows.data');

    expect(array_map(fn (array $row): string => $row['cells']['name'], $rows))->toBe($names);
})->with([
    'in stock' => ['in_stock', ['No warning', 'Plenty']],
    'low' => ['low', ['Few']],
    'out' => ['out', ['None']],
    'not counted' => ['not_counted', ['Uncounted']],
]);

it('shows staff the stock on quote lines and never the customer', function () {
    $item = CatalogueItem::factory()->create(['stock_quantity' => '7.7700']);
    $quote = MoneyFixtures::quote();
    QuoteLine::query()->where('quote_id', $quote->id)->update(['catalogue_item_id' => $item->id]);

    $this->get(route('catalogue.items.search', ['search' => $item->sku]))->assertJsonPath('items.0.stock.onHand', '7.7700');
    expect($this->get(route('quotes.edit', $quote))->inertiaProps('quote.lines.0.stock'))->toBe(['onHand' => '7.7700', 'level' => 'in_stock']);

    $quote->update(['status' => 'sent', 'sent_at' => now(), 'valid_until' => now()->addDays(5)->toDateString()]);
    $link = MoneyFixtures::link($quote);
    auth()->logout();
    $this->get('/p/'.$link->token)->assertOk()->assertDontSee('7.77')->assertDontSee('onHand');
});

it('lets only those change the stock who may', function (DefaultRole $role, int $status) {
    $item = CatalogueItem::factory()->create(['stock_quantity' => '5']);
    $this->actingAs(MoneyFixtures::user($role));

    $this->post(route('catalogue.items.stock', $item), ['kind' => 'count', 'quantity' => '1'])->assertStatus($status);
    $this->post(route('catalogue.items.stock.stop', $item))->assertStatus($status);
})->with([
    'manager' => [DefaultRole::Manager, 302],
    'accounts' => [DefaultRole::Accounts, 403],
    'agent' => [DefaultRole::Agent, 403],
]);
