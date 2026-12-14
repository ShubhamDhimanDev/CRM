<?php

use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\TaxSettings;
use App\Modules\Platform\Enums\TaxRounding;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Setting;
use Illuminate\Validation\ValidationException;

/**
 * @return array{key: string, name: string, percent: string, archived: bool}
 */
function taxRate(string $key, string $percent, bool $archived = false, ?string $name = null): array
{
    return ['key' => $key, 'name' => $name ?? ucfirst($key), 'percent' => $percent, 'archived' => $archived];
}

/**
 * @param  array<string, mixed>  $values
 */
function saveTax(array $values): TaxSettings
{
    return app(UpdateSettings::class)->handle(null, TaxSettings::class, $values);
}

/**
 * The validation errors of a save that must fail.
 *
 * @param  array<string, mixed>  $values
 * @return array<string, list<string>>
 */
function taxErrors(array $values): array
{
    try {
        saveTax($values);
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    throw new RuntimeException('The save was expected to fail validation.');
}

it('reads the generic defaults on a fresh install', function () {
    $tax = app(Settings::class)->get(TaxSettings::class);

    expect($tax->prices_include_tax)->toBeFalse()
        ->and($tax->rounding)->toBe(TaxRounding::PerLine)
        ->and($tax->tax_label)->toBe('Tax')
        ->and($tax->rates)->toBe([['key' => 'exempt', 'name' => 'No tax', 'percent' => '0.0000', 'archived' => false]])
        ->and($tax->defaultRate())->toBe(['key' => 'exempt', 'name' => 'No tax', 'percent' => '0.0000', 'archived' => false]);
});

it('stores percentages as four-decimal strings', function () {
    saveTax([
        'tax_label' => 'GST',
        'rates' => [taxRate('exempt', '0'), taxRate('standard', '10'), taxRate('reduced', '7.5'), taxRate('fine', '12.3456')],
        'default_rate_key' => 'standard',
    ]);

    expect(array_column(Setting::query()->where('group', 'platform.tax')->sole()->payload['rates'], 'percent'))
        ->toBe(['0.0000', '10.0000', '7.5000', '12.3456']);
});

it('records the rates in one audit entry', function () {
    saveTax(['rates' => [taxRate('exempt', '0.0000', name: 'No tax'), taxRate('standard', '20')], 'default_rate_key' => 'standard']);

    expect(AuditLog::query()->sole()->diff)->toBe([
        'before' => [
            'rates' => [['key' => 'exempt', 'name' => 'No tax', 'percent' => '0.0000', 'archived' => false]],
            'default_rate_key' => 'exempt',
        ],
        'after' => [
            'rates' => [
                ['key' => 'exempt', 'name' => 'No tax', 'percent' => '0.0000', 'archived' => false],
                ['key' => 'standard', 'name' => 'Standard', 'percent' => '20.0000', 'archived' => false],
            ],
            'default_rate_key' => 'standard',
        ],
    ]);
});

it('accepts values at the limits', function (array $values) {
    $saved = saveTax($values);

    expect($saved)->toBeInstanceOf(TaxSettings::class);
})->with([
    'label of 30 characters' => [['tax_label' => str_repeat('t', 30)]],
    'thirty rates' => [['rates' => [taxRate('exempt', '0'), ...array_map(fn (int $i): array => taxRate("rate_{$i}", '5'), range(1, 29))]]],
    'a rate of exactly 100 percent' => [['rates' => [taxRate('exempt', '0'), taxRate('full', '100.0000')]]],
    'a key of 64 characters' => [['rates' => [taxRate('exempt', '0'), taxRate('k'.str_repeat('x', 63), '5')]]],
    'a name of 100 characters' => [['rates' => [taxRate('exempt', '0', name: str_repeat('n', 100))]]],
]);

it('rejects invalid values and writes nothing', function (array $values, string $errorKey) {
    expect(taxErrors($values))->toHaveKey($errorKey)
        ->and(Setting::query()->count())->toBe(0)
        ->and(AuditLog::query()->count())->toBe(0);
})->with([
    'empty label' => [['tax_label' => ''], 'tax_label'],
    'label over 30 characters' => [['tax_label' => str_repeat('t', 31)], 'tax_label'],
    'no rates' => [['rates' => []], 'rates'],
    'thirty-one rates' => [['rates' => [taxRate('exempt', '0'), ...array_map(fn (int $i): array => taxRate("rate_{$i}", '5'), range(1, 30))]], 'rates'],
    'percent as a float' => [['rates' => [taxRate('exempt', '0'), ['key' => 'standard', 'name' => 'Standard', 'percent' => 10.5, 'archived' => false]]], 'rates.1.percent'],
    'percent as an integer' => [['rates' => [taxRate('exempt', '0'), ['key' => 'standard', 'name' => 'Standard', 'percent' => 10, 'archived' => false]]], 'rates.1.percent'],
    'percent over 100' => [['rates' => [taxRate('exempt', '0'), taxRate('standard', '100.0001')]], 'rates.1.percent'],
    'negative percent' => [['rates' => [taxRate('exempt', '0'), taxRate('standard', '-5')]], 'rates.1.percent'],
    'percent with five decimals' => [['rates' => [taxRate('exempt', '0'), taxRate('standard', '5.12345')]], 'rates.1.percent'],
    'percent in exponent form' => [['rates' => [taxRate('exempt', '0'), taxRate('standard', '1e2')]], 'rates.1.percent'],
    'upper-case key' => [['rates' => [taxRate('exempt', '0'), taxRate('Standard', '10')]], 'rates.1.key'],
    'key over 64 characters' => [['rates' => [taxRate('exempt', '0'), taxRate('k'.str_repeat('x', 64), '10')]], 'rates.1.key'],
    'duplicate key' => [['rates' => [taxRate('exempt', '0'), taxRate('exempt', '0')]], 'rates.1.key'],
    'name over 100 characters' => [['rates' => [taxRate('exempt', '0', name: str_repeat('n', 101))]], 'rates.0.name'],
    'unknown rounding' => [['rounding' => 'per_invoice'], 'rounding'],
]);

describe('guard', function () {
    beforeEach(function () {
        saveTax(['rates' => [taxRate('exempt', '0'), taxRate('standard', '10')], 'default_rate_key' => 'standard']);
    });

    it('refuses removing a rate', function () {
        expect(taxErrors(['rates' => [taxRate('standard', '10')]]))->toHaveKey('rates')
            ->and(app(Settings::class)->get(TaxSettings::class)->rate('exempt'))->not->toBeNull()
            ->and(AuditLog::query()->count())->toBe(1);
    });

    it('refuses changing a rate\'s percentage', function () {
        expect(taxErrors(['rates' => [taxRate('exempt', '0'), taxRate('standard', '12.5')]]))->toHaveKey('rates.1.percent')
            ->and(app(Settings::class)->get(TaxSettings::class)->rate('standard')['percent'] ?? null)->toBe('10.0000');
    });

    it('refuses a default rate that does not exist or is archived', function (array $values) {
        expect(taxErrors($values))->toHaveKey('default_rate_key');
    })->with([
        'missing' => [['default_rate_key' => 'reduced']],
        'archived' => [['rates' => [taxRate('exempt', '0'), taxRate('standard', '10', archived: true)], 'default_rate_key' => 'standard']],
    ]);

    it('allows archiving, renaming and reordering a rate and adding a new percent under a new key', function () {
        $saved = saveTax([
            'rates' => [taxRate('standard_2027', '12.5', name: 'GST'), taxRate('standard', '10', archived: true, name: 'GST (old)'), taxRate('exempt', '0')],
            'default_rate_key' => 'standard_2027',
        ]);

        expect(array_column($saved->activeRates(), 'key'))->toBe(['standard_2027', 'exempt'])
            ->and($saved->rate('standard'))->toBe(['key' => 'standard', 'name' => 'GST (old)', 'percent' => '10.0000', 'archived' => true])
            ->and($saved->defaultRate()['percent'])->toBe('12.5000');
    });
});
