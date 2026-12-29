<?php

use App\Modules\Billing\Queries\InvoiceMoneyValues;
use App\Modules\Catalogue\Queries\CatalogueMoneyValues;
use App\Modules\Contacts\Queries\CompanyMoneyValues;
use App\Modules\Payments\Queries\PaymentMoneyValues;
use App\Modules\Pipelines\Queries\DealMoneyValues;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Contracts\MoneyValueRegistry;
use App\Modules\Platform\Contracts\StoresMoneyValues;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Data\Settings\TaxSettings;
use App\Modules\Platform\Models\Setting;
use App\Modules\Quotes\Queries\QuoteMoneyValues;
use App\Modules\Reporting\Queries\AdSpendMoneyValues;
use Illuminate\Validation\ValidationException;

class FakeMoneyStore implements StoresMoneyValues
{
    public static bool $hasMoney = false;

    public static int $asked = 0;

    public function hasStoredMoneyValues(): bool
    {
        self::$asked++;

        return self::$hasMoney;
    }
}

class EmptyMoneyStore implements StoresMoneyValues
{
    public function hasStoredMoneyValues(): bool
    {
        return false;
    }
}

beforeEach(function () {
    FakeMoneyStore::$hasMoney = false;
    FakeMoneyStore::$asked = 0;
});

/**
 * @param  class-string<RegionalSettings|TaxSettings>  $group
 * @param  array<string, mixed>  $values
 * @return array<string, list<string>>
 */
function lockErrors(string $group, array $values): array
{
    try {
        app(UpdateSettings::class)->handle(null, $group, $values);
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    return [];
}

it('answers whether any registered module stores money, stopping at the first that does', function () {
    $registry = app(MoneyValueRegistry::class);
    $registry->register(EmptyMoneyStore::class);
    $withoutMoney = $registry->anyStored();
    FakeMoneyStore::$hasMoney = true;
    $registry->register(FakeMoneyStore::class);
    $registry->register(FakeMoneyStore::class);

    expect($withoutMoney)->toBeFalse()
        ->and($registry->anyStored())->toBeTrue()
        ->and($registry->stores())->toBe([CompanyMoneyValues::class, CatalogueMoneyValues::class, DealMoneyValues::class, QuoteMoneyValues::class, InvoiceMoneyValues::class, PaymentMoneyValues::class, AdSpendMoneyValues::class, EmptyMoneyStore::class, FakeMoneyStore::class])
        ->and(FakeMoneyStore::$asked)->toBe(1);
});

it('leaves both fields editable while no module stores money', function () {
    Setting::factory()->forGroup(RegionalSettings::class, ['currency' => 'AUD'])->create();
    app(MoneyValueRegistry::class)->register(FakeMoneyStore::class);

    $regional = app(UpdateSettings::class)->handle(null, RegionalSettings::class, ['currency' => 'NZD']);
    $tax = app(UpdateSettings::class)->handle(null, TaxSettings::class, ['prices_include_tax' => true]);

    expect($regional->currency)->toBe('NZD')
        ->and($tax->prices_include_tax)->toBeTrue();
});

it('locks a set currency and the tax basis once money is stored', function (string $group, array $values, string $field) {
    Setting::factory()->forGroup(RegionalSettings::class, ['currency' => 'AUD'])->create();
    app(MoneyValueRegistry::class)->register(FakeMoneyStore::class);
    FakeMoneyStore::$hasMoney = true;

    $errors = lockErrors($group, $values);

    expect($errors[$field] ?? [])->toBe(['This can no longer be changed because amounts have already been recorded.']);
})->with([
    'currency' => [RegionalSettings::class, ['currency' => 'NZD'], 'currency'],
    'prices include tax' => [TaxSettings::class, ['prices_include_tax' => true], 'prices_include_tax'],
]);

it('lets the installer set the first currency even when money is stored', function () {
    app(MoneyValueRegistry::class)->register(FakeMoneyStore::class);
    FakeMoneyStore::$hasMoney = true;

    expect(lockErrors(RegionalSettings::class, ['currency' => 'AUD']))->toBe([]);
});

it('asks the registry only when a locked field changes', function () {
    Setting::factory()->forGroup(RegionalSettings::class, ['currency' => 'AUD'])->create();
    app(MoneyValueRegistry::class)->register(FakeMoneyStore::class);
    FakeMoneyStore::$hasMoney = true;

    app(UpdateSettings::class)->handle(null, RegionalSettings::class, ['timezone' => 'Australia/Perth', 'currency' => 'AUD']);
    app(UpdateSettings::class)->handle(null, TaxSettings::class, ['tax_label' => 'GST', 'prices_include_tax' => false]);

    expect(FakeMoneyStore::$asked)->toBe(0);
});

it('refuses removing a currency once it is set, even with no money stored', function () {
    Setting::factory()->forGroup(RegionalSettings::class, ['currency' => 'AUD'])->create();

    $errors = lockErrors(RegionalSettings::class, ['currency' => null]);

    expect($errors['currency'] ?? [])->toBe(['The currency cannot be removed once it is set.'])
        ->and(Setting::query()->where('group', 'platform.regional')->sole()->payload['currency'])->toBe('AUD');
});
