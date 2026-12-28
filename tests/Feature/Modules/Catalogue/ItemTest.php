<?php

use App\Modules\Catalogue\Enums\ItemType;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Data\Settings\TaxSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Setting;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;
use Tests\Feature\Modules\Platform\Fixtures\CommittedData;

beforeEach(function () {
    CommittedData::begin();
    MoneyFixtures::business();
    $this->admin = MoneyFixtures::user(DefaultRole::Admin);
    $this->actingAs($this->admin);
});

afterEach(fn () => CommittedData::end());

/**
 * @param  array<string, mixed>  $values
 * @return array<string, mixed>
 */
function itemForm(array $values = []): array
{
    return ['type' => 'product', 'name' => 'Brake pad', 'sku' => 'BP-1', 'description' => null, 'unit' => 'set', 'sell_price' => '89.95', 'cost_price' => '41.1234', 'tax_rate_key' => null, 'is_active' => true, ...$values];
}

it('adds an item and keeps who did it', function () {
    $this->post(route('catalogue.items.store'), itemForm(['name' => ' Brake pad ', 'sku' => ' bp-1 ', 'unit' => ' ']))->assertSessionHasNoErrors();

    $item = CatalogueItem::query()->sole();
    expect($item)
        ->type->toBe(ItemType::Product)
        ->name->toBe('Brake pad')
        ->sku->toBe('bp-1')
        ->sku_normalized->toBe('BP-1')
        ->unit->toBeNull()
        ->sell_price->storageValue()->toBe('89.9500')
        ->cost_price->storageValue()->toBe('41.1234')
        ->created_by->toBe($this->admin->id)
        ->and(AuditLog::query()->where('event', 'catalogue.item.created')->sole()->actor_id)->toBe($this->admin->id);
});

it('refuses an item that cannot be right', function (array $values, string $field) {
    CatalogueItem::factory()->create(['sku' => 'TAKEN-1']);
    CatalogueItem::factory()->archived()->create(['sku' => 'OLD-1']);

    $this->post(route('catalogue.items.store'), itemForm($values))->assertSessionHasErrors($field);

    expect(CatalogueItem::query()->count())->toBe(2);
})->with([
    'no name' => [['name' => ' '], 'name'],
    'unknown type' => [['type' => 'gift'], 'type'],
    'SKU in use, written otherwise' => [['sku' => ' taken-1'], 'sku'],
    'SKU of an archived item' => [['sku' => 'OLD-1'], 'sku'],
    'price below zero' => [['sell_price' => '-1'], 'sell_price'],
    'price with five decimals' => [['sell_price' => '1.00001'], 'sell_price'],
    'price as a computer writes it' => [['sell_price' => '1e3'], 'sell_price'],
    'cost below zero' => [['cost_price' => '-1'], 'cost_price'],
    'archived tax rate' => [['tax_rate_key' => 'old'], 'tax_rate_key'],
    'unknown tax rate' => [['tax_rate_key' => 'vat'], 'tax_rate_key'],
]);

it('lets an item keep a tax rate that was archived since', function () {
    $item = CatalogueItem::factory()->create(['tax_rate_key' => 'old']);

    $this->put(route('catalogue.items.update', $item), itemForm(['tax_rate_key' => 'old', 'sell_price' => '90']))->assertSessionHasNoErrors();

    expect($item->refresh())->tax_rate_key->toBe('old')->sell_price->storageValue()->toBe('90.0000');
});

it('enters no price before the currency is chosen', function () {
    Setting::query()->where('group', RegionalSettings::group())->delete();
    app()->forgetScopedInstances();

    $this->post(route('catalogue.items.store'), itemForm())->assertSessionHasErrors('sell_price');
});

it('leaves quotes and invoices as they are when an item changes', function () {
    $item = CatalogueItem::factory()->create(['name' => 'Brake pad', 'sell_price' => '100.0000']);
    $quote = MoneyFixtures::quote();
    $quote->lines()->first()->update(['catalogue_item_id' => $item->id, 'description' => 'Brake pad', 'unit_price' => '100.0000']);

    $this->put(route('catalogue.items.update', $item), itemForm(['name' => 'Brake pad, new', 'sell_price' => '150']))->assertSessionHasNoErrors();
    $this->post(route('catalogue.items.archive', $item));

    expect($quote->lines()->first())->description->toBe('Brake pad')->unit_price->storageValue()->toBe('100.0000');
});

it('offers an item for lines until it is switched off or archived', function () {
    CatalogueItem::factory()->create(['name' => 'Brake pad front', 'sku' => 'BP-1']);
    CatalogueItem::factory()->inactive()->create(['name' => 'Brake pad rear', 'sku' => 'BP-2']);
    $archived = CatalogueItem::factory()->create(['name' => 'Brake pad old', 'sku' => 'BP-3']);
    $search = fn (string $term): array => array_column($this->getJson(route('catalogue.items.search', ['search' => $term]))->assertOk()->json('items'), 'name');

    $this->post(route('catalogue.items.archive', $archived))->assertSessionHasNoErrors();

    expect($search('brake'))->toBe(['Brake pad front'])
        ->and($search('bp-'))->toBe(['Brake pad front'])
        ->and($search('100%_'))->toBe([]);

    $this->post(route('catalogue.items.unarchive', $archived))->assertSessionHasNoErrors();

    expect($search('brake'))->toBe(['Brake pad front', 'Brake pad old']);
});

it('counts items on the default rate when the list is filtered by it', function () {
    CatalogueItem::factory()->create(['name' => 'Follows', 'tax_rate_key' => null]);
    CatalogueItem::factory()->create(['name' => 'Chosen', 'tax_rate_key' => 'gst']);
    CatalogueItem::factory()->create(['name' => 'Exempt', 'tax_rate_key' => 'exempt']);
    $names = fn (string $rate): array => array_map(fn (array $row): string => $row['cells']['name'], $this->get(route('catalogue.items.index', ['filters' => [['filter' => 'tax_rate', 'operator' => 'is_any_of', 'value' => [$rate]]]]))->inertiaProps('rows.data'));

    expect($names('gst'))->toBe(['Chosen', 'Follows'])->and($names('exempt'))->toBe(['Exempt']);
});

it('keeps the currency and the tax basis once there are prices', function (Closure $store) {
    $store();
    $change = fn (string $group, array $values): Closure => fn () => app(UpdateSettings::class)->handle(null, $group, $values);

    expect($change(RegionalSettings::class, ['currency' => 'JPY']))->toThrow(ValidationException::class)
        ->and($change(TaxSettings::class, ['prices_include_tax' => false]))->toThrow(ValidationException::class);
})->with([
    'archived item' => [fn () => CatalogueItem::factory()->archived()->create()],
    'quote' => [fn () => MoneyFixtures::quote()],
    'invoice' => [fn () => MoneyFixtures::invoice()],
]);

it('lets each role do with the catalogue what it may', function (DefaultRole $role, int $view, bool $seesCost, int $write) {
    $item = CatalogueItem::factory()->priced('99.0000', '37.1300')->create(['name' => 'Wiper']);
    $this->actingAs(MoneyFixtures::user($role));

    foreach (['catalogue.items.index' => [], 'catalogue.items.search' => ['search' => 'wiper'], 'catalogue.items.show' => ['item' => $item->id]] as $route => $parameters) {
        $response = $this->get(route($route, $parameters))->assertStatus($view);

        if ($view === 200 && $route !== 'catalogue.items.index') {
            expect(str_contains(htmlspecialchars_decode((string) $response->getContent()), '37.13'))->toBe($seesCost);
        }
    }

    $this->post(route('catalogue.items.export'))->assertStatus($view);
    $this->post(route('catalogue.items.store'), itemForm($seesCost ? [] : ['cost_price' => null]))->assertStatus($write);
    $this->put(route('catalogue.items.update', $item), itemForm(['sku' => 'BP-9', ...($seesCost ? [] : ['cost_price' => null])]))->assertStatus($write);
    $this->post(route('catalogue.items.archive', $item))->assertStatus($write);
    $this->post(route('catalogue.items.unarchive', $item))->assertStatus($write);
    $this->postJson(route('catalogue.price-changes.preview'), ['filters' => [], 'target' => 'sell', 'operation' => 'percent', 'value' => '5'])->assertStatus($write === 302 ? 200 : 403);
})->with(fn (): array => [
    'admin' => [DefaultRole::Admin, 200, true, 302],
    'manager' => [DefaultRole::Manager, 200, true, 403],
    'accounts' => [DefaultRole::Accounts, 200, true, 403],
    'agent' => [DefaultRole::Agent, 200, false, 403],
]);

it('hides cost prices in every way the catalogue is read', function () {
    $item = CatalogueItem::factory()->priced('99.0000', '37.1300')->create();
    $this->actingAs(userWithPermissions([CatalogueItem::VIEW_PERMISSION, CatalogueItem::UPDATE_PERMISSION]));

    $page = $this->get(route('catalogue.items.show', $item))->assertOk()->inertiaProps('item');
    $list = json_encode($this->get(route('catalogue.items.index'))->inertiaPage()['props']);
    $file = $this->post(route('catalogue.items.export'))->streamedContent();
    $filter = ['filters' => [['filter' => 'cost_price', 'operator' => 'gte', 'value' => '37']]];

    expect($page)->not->toHaveKey('costPrice')
        ->and($list)->not->toContain('37.13')->not->toContain('cost_price')
        ->and($file)->not->toContain('37.13')
        ->and($this->postJson(route('catalogue.price-changes.preview'), [...$filter, 'target' => 'sell', 'operation' => 'percent', 'value' => '5'])->assertUnprocessable()->json('changes'))->toBeNull();

    $this->getJson(route('catalogue.items.index', ['sort' => 'cost_price']))->assertJsonValidationErrorFor('sort');
    $this->getJson(route('catalogue.items.index', ['columns' => 'name,cost_price']))->assertJsonValidationErrorFor('columns');

    // The cost price they cannot see must not be changed or emptied either.
    $this->put(route('catalogue.items.update', $item), itemForm(['cost_price' => '1']))->assertSessionHasErrors('cost_price');
    $form = itemForm();
    unset($form['cost_price']);
    $this->put(route('catalogue.items.update', $item), $form)->assertSessionHasNoErrors();

    expect($item->refresh())->name->toBe('Brake pad')->cost_price->storageValue()->toBe('37.1300');
});
