<?php

use App\Models\User;
use App\Modules\Catalogue\Enums\ItemType;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Platform\Actions\SaveCustomFieldValues;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Data\Settings\TaxSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\CustomField;
use App\Modules\Platform\Models\ImportRun;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

beforeEach(function () {
    Storage::fake(ImportRun::DISK);
    MoneyFixtures::business();
    $this->admin = MoneyFixtures::user(DefaultRole::Admin);
    $this->actingAs($this->admin);
});

/**
 * Imports a file as the signed-in user, with a field for each column.
 *
 * @param  list<string>  $fields
 * @param  array<string, mixed>  $options
 */
function importItems(string $csv, array $fields, array $options = []): ImportRun
{
    test()->post(route('platform.imports.store'), [
        'importer' => 'catalogue.items',
        'file' => UploadedFile::fake()->createWithContent('items.csv', $csv),
    ])->assertSessionHasNoErrors();
    $run = ImportRun::query()->latest('id')->firstOrFail();

    test()->put(route('platform.imports.start', $run), [
        'mapping' => $fields,
        'options' => ['type' => 'product', 'update_existing' => true, ...$options],
    ])->assertSessionHasNoErrors();

    return $run->refresh();
}

/**
 * The outcome and the reason of each row in the report of an import.
 *
 * @return list<array{string|null, string|null}>
 */
function importReport(ImportRun $run): array
{
    return array_map(fn (array $row): array => [$row[1], $row[2]], exportedRows(test()->get($run->reportUrl())->assertOk()->streamedContent()));
}

/**
 * @return array{created: int, updated: int, rejected: int}
 */
function importCounts(ImportRun $run): array
{
    return ['created' => $run->created_count, 'updated' => $run->updated_count, 'rejected' => $run->rejected_count];
}

it('adds an item with everything the row says', function () {
    CustomField::factory()->forEntity(CatalogueItem::ALIAS)->text()->create(['key' => 'brand', 'label' => 'Brand']);

    $run = importItems(
        "Name,Code,Type,Price,Cost,Tax,Unit,Details,Status,Brand\nBrake pad,bp-1,Product,\"$1,250.50\",41.1234,no tax,set,For the front,no,Acme\n",
        ['item.name', 'item.sku', 'item.type', 'item.sell_price', 'item.cost_price', 'item.tax_rate', 'item.unit', 'item.description', 'item.active', 'cf.brand'],
    );

    expect(importCounts($run))->toBe(['created' => 1, 'updated' => 0, 'rejected' => 0])
        ->and(CatalogueItem::query()->sole())
        ->name->toBe('Brake pad')
        ->sku->toBe('bp-1')
        ->type->toBe(ItemType::Product)
        ->sell_price->storageValue()->toBe('1250.5000')
        ->cost_price->storageValue()->toBe('41.1234')
        ->tax_rate_key->toBe('exempt')
        ->unit->toBe('set')
        ->description->toBe('For the front')
        ->is_active->toBeFalse()
        ->created_by->toBe($this->admin->id)
        ->and(app(CustomFields::class)->valuesFor(CatalogueItem::query()->sole()))->toEqual(['brand' => 'Acme'])
        ->and(AuditLog::query()->where('event', 'catalogue.item.created')->sole()->actor_id)->toBe($this->admin->id);
});

it('adds an item from a name and a price alone', function () {
    importItems("Name,Price\nTyre fitting,45\n", ['item.name', 'item.sell_price'], ['type' => 'service']);

    expect(CatalogueItem::query()->sole())
        ->type->toBe(ItemType::Service)
        ->sku->toBeNull()
        ->cost_price->toBeNull()
        ->tax_rate_key->toBeNull()
        ->is_active->toBeTrue();
});

it('changes the item with the SKU, and leaves what the row does not say', function () {
    $item = CatalogueItem::factory()->service()->priced('89.95', '41.1234')->create([
        'sku' => 'BP-1', 'name' => 'Brake pad', 'description' => 'For the front', 'tax_rate_key' => 'exempt', 'is_active' => false,
    ]);
    $other = CatalogueItem::factory()->create(['sku' => 'BP-10']);

    $run = importItems(
        "Name,Code,Type,Price,Cost,Tax,Unit,Details,Status\nBrake pads, bp-1 ,,99,,,,,\n",
        ['item.name', 'item.sku', 'item.type', 'item.sell_price', 'item.cost_price', 'item.tax_rate', 'item.unit', 'item.description', 'item.active'],
    );

    expect(importCounts($run))->toBe(['created' => 0, 'updated' => 1, 'rejected' => 0])
        ->and($item->refresh())
        ->name->toBe('Brake pads')
        ->sku->toBe('BP-1')
        ->type->toBe(ItemType::Service)
        ->sell_price->storageValue()->toBe('99.0000')
        ->cost_price->storageValue()->toBe('41.1234')
        ->tax_rate_key->toBe('exempt')
        ->unit->toBe('hour')
        ->description->toBe('For the front')
        ->is_active->toBeFalse()
        ->updated_by->toBe($this->admin->id)
        ->and($other->refresh()->sell_price->storageValue())->toBe('99.0000')
        ->and($other->updated_by)->toBeNull();
});

it('adds nothing twice when a file is imported again', function () {
    $file = "Name,Code,Price\nBrake pad,BP-1,89.95\nTyre fitting,,45\n";
    $fields = ['item.name', 'item.sku', 'item.sell_price'];
    importItems($file, $fields);

    $again = importItems($file, $fields);

    expect(CatalogueItem::query()->count())->toBe(2)
        ->and(importReport($again))->toBe([
            ['Updated', 'Nothing to change: the item already had these details.'],
            ['Rejected', 'There is already an item with this name. Give the row its SKU to change that item.'],
        ])
        ->and(AuditLog::query()->where('event', 'catalogue.item.updated')->exists())->toBeFalse();
});

it('takes the last row when a file holds a SKU twice', function () {
    $run = importItems("Name,Code,Price\nBrake pad,BP-1,80\nBrake pad,bp-1,90\n", ['item.name', 'item.sku', 'item.sell_price']);

    expect(importCounts($run))->toBe(['created' => 1, 'updated' => 1, 'rejected' => 0])
        ->and(CatalogueItem::query()->sole()->sell_price->storageValue())->toBe('90.0000');
});

it('takes a name without a SKU when only an archived item has it', function () {
    CatalogueItem::factory()->archived()->create(['name' => 'Tyre fitting']);

    expect(importCounts(importItems("Name,Price\nTyre fitting,45\n", ['item.name', 'item.sell_price']))['created'])->toBe(1);
});

it('leaves existing items alone when asked to', function () {
    $item = CatalogueItem::factory()->priced('89.95')->create(['sku' => 'BP-1', 'name' => 'Brake pad']);

    $run = importItems("Name,Code,Price\nBrake pads,bp-1,99\nOil,OIL-1,30\n", ['item.name', 'item.sku', 'item.sell_price'], ['update_existing' => false]);

    expect(importReport($run))->toBe([['Rejected', 'The item "Brake pad" already has this SKU.'], ['Created', '']])
        ->and($item->refresh()->sell_price->storageValue())->toBe('89.9500');
});

it('reports a row that cannot be right and imports the others', function (string $row, string $reason) {
    CatalogueItem::factory()->archived()->create(['sku' => 'OLD-1', 'name' => 'Drum brake']);

    $run = importItems("Name,Code,Type,Price,Tax,Status\n{$row}\nOil,OIL-1,,30,,\n", ['item.name', 'item.sku', 'item.type', 'item.sell_price', 'item.tax_rate', 'item.active']);

    expect(importReport($run))->toBe([['Rejected', $reason], ['Created', '']])
        ->and(CatalogueItem::query()->whereNull('archived_at')->pluck('name')->all())->toBe(['Oil']);
})->with([
    'no name' => [',BP-1,,10,,', 'The name field is required.'],
    'no price' => ['Brake pad,BP-1,,,,', 'The sell price field is required.'],
    'no number for a price' => ['Brake pad,BP-1,,call us,,', 'Enter a price such as 12.50, with at most four decimal places.'],
    'price below zero' => ['Brake pad,BP-1,,-5,,', 'Enter a price such as 12.50, with at most four decimal places.'],
    'unknown type' => ['Brake pad,BP-1,Gift,10,,', 'The type must be one of: Product, Service.'],
    'unknown tax rate' => ['Brake pad,BP-1,,10,VAT,', 'There is no tax rate "VAT".'],
    'archived tax rate' => ['Brake pad,BP-1,,10,Old GST,', 'There is no tax rate "Old GST".'],
    'unknown status' => ['Brake pad,BP-1,,10,,maybe', 'Whether the item is active must be yes or no.'],
    'archived as a status' => ['Brake pad,BP-1,,10,,Archived', 'Whether the item is active must be yes or no.'],
    'SKU of an archived item' => ['Brake pad,old-1,,10,,', 'The archived item "Drum brake" already has this SKU.'],
]);

it('reads the price as people type it', function (string $price, string $stored) {
    importItems("Name;Price\nBrake pad;{$price}\n", ['item.name', 'item.sell_price']);

    expect(CatalogueItem::query()->sole()->sell_price->storageValue())->toBe($stored);
})->with([
    'plain' => ['12.5', '12.5000'],
    'currency sign' => ['$ 12.50', '12.5000'],
    'thousands' => ['1,234,567.89', '1234567.8900'],
    'free' => ['0', '0.0000'],
]);

it('reads the status as yes or no, or as the list shows it', function (string $status, bool $isActive) {
    importItems("Name,Price,Status\nBrake pad,10,{$status}\n", ['item.name', 'item.sell_price', 'item.active']);

    expect(CatalogueItem::query()->sole()->is_active)->toBe($isActive);
})->with([['yes', true], ['No', false], ['1', true], ['0', false], ['active', true], ['Switched off', false]]);

describe('tax rates', function () {
    beforeEach(function () {
        $this->rates = fn (string $default, array $rates) => app(UpdateSettings::class)->handle(null, TaxSettings::class, [
            'prices_include_tax' => true, 'rounding' => 'per_document', 'tax_label' => 'GST', 'default_rate_key' => $default,
            'rates' => array_map(fn (array $rate): array => ['key' => $rate[0], 'name' => $rate[1], 'percent' => $rate[2], 'archived' => $rate[3] ?? false], [
                ['exempt', 'No tax', '0.0000'], ['old', 'Old GST', '12.5000', true], ...$rates,
            ]),
        ]);
        $this->rateAfter = function (?string $rate, string $cell): ?string {
            $item = CatalogueItem::factory()->create(['sku' => 'BP-1', 'name' => 'Brake pad', 'tax_rate_key' => $rate]);
            importItems("Name,Code,Price,Tax\nBrake pad,BP-1,10,{$cell}\n", ['item.name', 'item.sku', 'item.sell_price', 'item.tax_rate']);
            expect($item->refresh()->sell_price->storageValue())->toBe('10.0000');

            return $item->tax_rate_key;
        };
    });

    it('sets the rate the row names', function (?string $before, string $cell, ?string $after) {
        expect(($this->rateAfter)($before, $cell))->toBe($after);
    })->with([
        'by its name' => [null, 'no tax', 'exempt'],
        'by its key' => [null, 'exempt', 'exempt'],
        'the default rate, which the item follows' => [null, 'GST', null],
        'the default rate, for an item with another one' => ['exempt', 'GST', 'gst'],
        'its own rate, archived since' => ['old', 'Old GST', 'old'],
    ]);

    it('keeps the archived rate of an item when a new rate has its name', function () {
        ($this->rates)('gst_15', [['gst', 'GST', '10.0000', true], ['gst_15', 'GST', '15.0000']]);

        expect(($this->rateAfter)('gst', 'GST'))->toBe('gst');
    });

    it('keeps the default rate of an item when another rate has its name', function () {
        ($this->rates)('gst', [['gst', 'GST', '10.0000'], ['gst_15', 'GST', '15.0000']]);

        expect(($this->rateAfter)(null, 'GST'))->toBeNull();
    });

    it('refuses a name that two rates have', function () {
        ($this->rates)('gst', [['gst', 'GST', '10.0000'], ['a', 'Reduced', '5.0000'], ['b', 'Reduced', '7.0000']]);

        expect(importReport(importItems("Name,Price,Tax\nBrake pad,10,reduced\nOil,10,b\n", ['item.name', 'item.sell_price', 'item.tax_rate'])))
            ->toBe([['Rejected', 'More than one tax rate is called "reduced".'], ['Created', '']])
            ->and(CatalogueItem::query()->sole()->tax_rate_key)->toBe('b');
    });
});

it('imports its own export without changing anything', function () {
    CustomField::factory()->forEntity(CatalogueItem::ALIAS)->text()->create(['key' => 'brand', 'label' => 'Brand']);
    $alternator = CatalogueItem::factory()->priced('1250.5000', '41.1234')->create(['sku' => 'A-1', 'name' => 'Alternator']);
    app(SaveCustomFieldValues::class)->handle($alternator, ['brand' => 'Acme'], $this->admin);
    CatalogueItem::factory()->service()->inactive()->priced('45.0000')->create(['sku' => 'B-1', 'name' => '=Balance, "all" wheels', 'tax_rate_key' => 'exempt']);
    CatalogueItem::factory()->create(['sku' => 'C-1', 'name' => 'Clutch', 'tax_rate_key' => 'old']);
    $before = CatalogueItem::query()->orderBy('id')->get()->map->getAttributes()->all();
    $columns = ['name', 'sku', 'type', 'unit', 'sell_price', 'cost_price', 'tax_rate', 'status', 'cf.brand'];

    $export = $this->post(route('catalogue.items.export'), ['columns' => $columns])->assertOk()->streamedContent();
    expect(exportedRows($export))->toHaveCount(3)->each->toHaveCount(9);
    $run = importItems($export, ['item.name', 'item.sku', 'item.type', 'item.unit', 'item.sell_price', 'item.cost_price', 'item.tax_rate', 'item.active', 'cf.brand']);

    expect(importReport($run))->toBe(array_fill(0, 3, ['Updated', 'Nothing to change: the item already had these details.']))
        ->and(CatalogueItem::query()->orderBy('id')->get()->map->getAttributes()->all())->toEqual($before);
});

describe('cost prices', function () {
    beforeEach(function () {
        $this->actingAs(userWithPermissions([CatalogueItem::VIEW_PERMISSION, CatalogueItem::UPDATE_PERMISSION]));
    });

    it('offers no cost price to a user who may not see it', function () {
        CatalogueItem::factory()->priced('10', '4')->create(['sku' => 'BP-1', 'name' => 'Brake pad']);
        $this->post(route('platform.imports.store'), ['importer' => 'catalogue.items', 'file' => UploadedFile::fake()->createWithContent('items.csv', "Name,Code,Price,Cost\nBrake pad,BP-1,11,1\n")]);
        $run = ImportRun::query()->sole();

        expect(collect($this->get(route('platform.imports.show', $run))->assertOk()->inertiaProps('setup.fields'))->pluck('key'))->toContain('item.sell_price')->not->toContain('item.cost_price');
        $this->put(route('platform.imports.start', $run), [
            'mapping' => ['item.name', 'item.sku', 'item.sell_price', 'item.cost_price'],
            'options' => ['type' => 'product', 'update_existing' => true],
        ])->assertSessionHasErrors();
        expect(CatalogueItem::query()->sole()->cost_price->storageValue())->toBe('4.0000');
    });

    it('keeps the cost price when such a user imports', function () {
        $item = CatalogueItem::factory()->priced('10', '4')->create(['sku' => 'BP-1', 'name' => 'Brake pad']);

        importItems("Name,Code,Price\nBrake pad,BP-1,11\n", ['item.name', 'item.sku', 'item.sell_price']);

        expect($item->refresh()->sell_price->storageValue())->toBe('11.0000')
            ->and($item->cost_price->storageValue())->toBe('4.0000');
    });
});

it('refuses the import to a role that may not import files', function (DefaultRole $role) {
    $this->actingAs(MoneyFixtures::user($role));

    $this->post(route('platform.imports.store'), ['importer' => 'catalogue.items', 'file' => UploadedFile::fake()->createWithContent('items.csv', "Name,Price\nOil,3\n")])->assertForbidden();

    expect(ImportRun::query()->count())->toBe(0);
})->with([[DefaultRole::Manager], [DefaultRole::Agent], [DefaultRole::FieldTechnician], [DefaultRole::Accounts]]);

it('sets the quantity on hand from the file, for those who may', function () {
    $item = CatalogueItem::factory()->create(['sku' => 'BP-1', 'name' => 'Brake pad', 'sell_price' => '11.0000', 'stock_quantity' => '3']);
    $run = importItems("Name,SKU,Price,Stock\nBrake pad,BP-1,11,\"1,250\"\nWiper,W-1,5,0\nBulb,B-1,5,many\n", ['item.name', 'item.sku', 'item.sell_price', 'item.stock']);

    expect(importCounts($run))->toMatchArray(['created' => 1, 'updated' => 1, 'rejected' => 1])
        ->and($item->refresh()->stock_quantity)->toBe('1250.0000')
        ->and(CatalogueItem::query()->where('sku', 'W-1')->sole()->stock_quantity)->toBe('0.0000')
        ->and(CatalogueItem::query()->where('sku', 'B-1')->exists())->toBeFalse();
});
