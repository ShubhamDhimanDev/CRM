<?php

use App\Modules\Platform\Data\Decimal;

it('keeps the decimal places of the exact result', function () {
    expect((new Decimal('1.50'))->add('0.255')->value)->toBe('1.755')
        ->and((new Decimal('1.50'))->sub('1.5')->value)->toBe('0.00')
        ->and((new Decimal('1.50'))->mul('0.10')->value)->toBe('0.1500')
        ->and((new Decimal('0.1'))->pow(3)->value)->toBe('0.001')
        ->and((new Decimal('10.05'))->mod('0.1')->value)->toBe('0.05');
});

it('cuts a quotient off at the places asked for', function () {
    expect((new Decimal('2'))->div(3, 4)->value)->toBe('0.6666')
        ->and((new Decimal('-2'))->div(3, 0)->value)->toBe('0');
});

it('rounds half away from zero and fills up the places', function (string $value, int $scale, string $rounded) {
    expect((new Decimal($value))->round($scale)->value)->toBe($rounded);
})->with([
    ['2.5', 0, '3'],
    ['-2.5', 0, '-3'],
    ['2.4999999999999999999999', 0, '2'],
    ['1.005', 2, '1.01'],
    ['-1.005', 2, '-1.01'],
    ['-0.004', 2, '0.00'],
    ['7', 4, '7.0000'],
]);

it('compares by value, not by decimal places', function () {
    expect((new Decimal('1.10'))->compare('1.1'))->toBe(0)
        ->and((new Decimal('-1'))->compare(0))->toBeLessThan(0)
        ->and((new Decimal('0.0001'))->compare(0))->toBeGreaterThan(0);
});

it('refuses text that is not a plain decimal', function (string $value) {
    new Decimal($value);
})->with(['1e3', '1,5', 'abc'])->throws(ValueError::class);
