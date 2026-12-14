<?php

use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Models\Setting;

it('gives the ISO 4217 minor units of a currency', function (string $code, int $minorUnits) {
    expect(Currency::of($code)->minorUnits())->toBe($minorUnits);
})->with([
    'yen has none' => ['JPY', 0],
    'Australian dollar has two' => ['AUD', 2],
    'Kuwaiti dinar has three' => ['KWD', 3],
]);

it('rejects a code that is not an active ISO 4217 currency', function (string $code) {
    expect(fn () => Currency::of($code))->toThrow(InvalidArgumentException::class);
})->with(['ABC', 'usd', 'XAU', 'CLF']);

it('reads the install currency from the regional settings', function () {
    Setting::factory()->forGroup(RegionalSettings::class, ['currency' => 'NZD'])->create();

    expect(Currency::install()->code)->toBe('NZD');
});

it('refuses to guess the install currency before it is set', function () {
    expect(fn () => Currency::install())->toThrow(LogicException::class);
});
