<?php

use App\Modules\Catalogue\Actions\CalculateTotals;
use App\Modules\Catalogue\Data\DocumentDiscount;
use App\Modules\Catalogue\Data\DocumentInput;
use App\Modules\Catalogue\Data\DocumentLineInput;
use App\Modules\Catalogue\Data\DocumentTaxRate;
use App\Modules\Catalogue\Data\DocumentTotals;
use App\Modules\Catalogue\Enums\DiscountType;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Decimal;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Enums\TaxRounding;
use Illuminate\Validation\ValidationException;

/**
 * @param  list<array{0: string, 1: string, 2: string, 3?: DocumentDiscount}>  $lines  Quantity, unit price, tax percent and discount
 */
function documentTotals(array $lines, bool $pricesIncludeTax, TaxRounding $rounding, string $currency = 'AUD', ?DocumentDiscount $discount = null): DocumentTotals
{
    return app(CalculateTotals::class)->handle(new DocumentInput(
        array_map(fn (array $line): DocumentLineInput => new DocumentLineInput($line[0], $line[1], new DocumentTaxRate("rate_{$line[2]}", 'Tax', $line[2]), $line[3] ?? null), $lines),
        $pricesIncludeTax,
        $rounding,
        Currency::of($currency),
        $discount,
    ));
}

/**
 * @param  list<Money>  $amounts
 */
function addedUp(array $amounts): string
{
    return array_reduce($amounts, fn (Money $sum, Money $amount): Money => $sum->plus($amount), Money::zero())->storageValue();
}

it('calculates documents worked out by hand', function (array $lines, bool $pricesIncludeTax, TaxRounding $rounding, string $currency, ?DocumentDiscount $discount, array $expected) {
    $totals = documentTotals($lines, $pricesIncludeTax, $rounding, $currency, $discount);

    expect([
        $totals->subtotal->storageValue(),
        $totals->discountTotal->storageValue(),
        $totals->netTotal->storageValue(),
        $totals->taxTotal->storageValue(),
        $totals->total->storageValue(),
    ])->toBe($expected);
})->with([
    'tax included, one line' => [[['1', '110', '10']], true, TaxRounding::PerLine, 'AUD', null, ['110.0000', '0.0000', '100.0000', '10.0000', '110.0000']],
    'tax added, one line' => [[['1', '100', '10']], false, TaxRounding::PerLine, 'AUD', null, ['100.0000', '0.0000', '100.0000', '10.0000', '110.0000']],
    // 3 x 0.05 tax rounds up on every line; 0.45 x 10% = 0.045 once for the document.
    'tax added, rounded per line' => [[['1', '0.45', '10'], ['1', '0.45', '10'], ['1', '0.45', '10']], false, TaxRounding::PerLine, 'AUD', null, ['1.3500', '0.0000', '1.3500', '0.1500', '1.5000']],
    'tax added, rounded for the document' => [[['1', '0.45', '10'], ['1', '0.45', '10'], ['1', '0.45', '10']], false, TaxRounding::PerDocument, 'AUD', null, ['1.3500', '0.0000', '1.3500', '0.1400', '1.4900']],
    'no decimals' => [[['3', '333', '10']], true, TaxRounding::PerDocument, 'JPY', null, ['999.0000', '0.0000', '908.0000', '91.0000', '999.0000']],
    'three decimals' => [[['1.5', '1.111', '5']], false, TaxRounding::PerLine, 'KWD', null, ['1.6670', '0.0000', '1.6670', '0.0830', '1.7500']],
    'line and document discount' => [[['2', '50', '10', new DocumentDiscount(DiscountType::Percent, '10')], ['1', '10', '0']], false, TaxRounding::PerLine, 'AUD', new DocumentDiscount(DiscountType::Amount, '10'), ['110.0000', '20.0000', '90.0000', '8.1000', '98.1000']],
    'everything discounted' => [[['1', '80', '10']], true, TaxRounding::PerDocument, 'AUD', new DocumentDiscount(DiscountType::Percent, '100'), ['80.0000', '80.0000', '0.0000', '0.0000', '0.0000']],
    'no lines' => [[], true, TaxRounding::PerDocument, 'AUD', null, ['0.0000', '0.0000', '0.0000', '0.0000', '0.0000']],
]);

it('adds up on random documents', function (string $currency, bool $pricesIncludeTax, TaxRounding $rounding) {
    $decimals = Currency::of($currency)->minorUnits();
    $halfUnit = Money::of($decimals === 0 ? '0.5' : '0.'.str_repeat('0', $decimals).'5');
    // The same documents on every run, so that a failure can be repeated.
    mt_srand(crc32("{$currency}:{$pricesIncludeTax}:{$rounding->value}"));
    $number = fn (int $whole, int $places): string => mt_rand(0, $whole).($places === 0 ? '' : '.'.str_pad((string) mt_rand(0, 10 ** $places - 1), $places, '0', STR_PAD_LEFT));
    $discount = fn (): ?DocumentDiscount => match (mt_rand(0, 2)) {
        0 => new DocumentDiscount(DiscountType::Percent, $number(99, 4)),
        default => null,
    };

    foreach (range(1, 60) as $run) {
        $lines = [];

        foreach (range(1, mt_rand(1, 9)) as $ignored) {
            $lines[] = [$number(12, 4), $number(900, 4), ['0', '5', '10', '8.875'][mt_rand(0, 3)], $discount()];
        }

        $totals = documentTotals(array_map(fn (array $line): array => $line[3] === null ? array_slice($line, 0, 3) : $line, $lines), $pricesIncludeTax, $rounding, $currency, $discount());
        $sums = [
            'net + tax = total' => [$totals->netTotal->plus($totals->taxTotal), $totals->total],
            'subtotal - discount = amounts' => [$totals->subtotal->minus($totals->discountTotal), $pricesIncludeTax ? $totals->total : $totals->netTotal],
        ];

        foreach ($sums as [$left, $right]) {
            expect($left->storageValue())->toBe($right->storageValue());
        }

        expect(addedUp(array_column($totals->lines, 'net')))->toBe($totals->netTotal->storageValue())
            ->and(addedUp(array_column($totals->lines, 'tax')))->toBe($totals->taxTotal->storageValue())
            ->and(addedUp(array_column($totals->lines, 'total')))->toBe($totals->total->storageValue())
            ->and(addedUp(array_column($totals->taxes, 'net')))->toBe($totals->netTotal->storageValue())
            ->and(addedUp(array_column($totals->taxes, 'tax')))->toBe($totals->taxTotal->storageValue());

        foreach ($totals->lines as $line) {
            expect($line->net->plus($line->tax)->equals($line->total))->toBeTrue()
                ->and($line->total->equals($line->total->rounded(Currency::of($currency))))->toBeTrue()
                ->and($line->tax->isNegative())->toBeFalse()
                ->and($line->net->isNegative())->toBeFalse();
        }

        // The tax of a rate is off by at most half a unit, once per line or once per document.
        foreach ($totals->taxes as $tax) {
            $base = $pricesIncludeTax ? $tax->net->plus($tax->tax) : $tax->net;
            $exact = $base->amount->mul($tax->rate->percent)->div($pricesIncludeTax ? (new Decimal($tax->rate->percent))->add(100) : new Decimal(100), 20);
            $difference = $tax->tax->amount->sub($exact);
            $allowed = $halfUnit->amount->mul((string) ($rounding === TaxRounding::PerDocument ? 1 : count($lines)));

            expect($difference->compare($allowed))->toBeLessThanOrEqual(0)
                ->and($difference->mul('-1')->compare($allowed))->toBeLessThanOrEqual(0);
        }
    }
})->with(['JPY', 'AUD', 'KWD'])->with(['tax included' => true, 'tax added' => false])->with(['per line' => TaxRounding::PerLine, 'per document' => TaxRounding::PerDocument]);

it('refuses a wrong value at its field', function (array $lines, ?DocumentDiscount $discount, string $field, string $currency = 'AUD') {
    expect(fn () => documentTotals($lines, true, TaxRounding::PerLine, $currency, $discount))
        ->toThrow(fn (ValidationException $exception) => expect(array_keys($exception->errors()))->toBe([$field]));
})->with([
    'negative price' => [[['1', '-5', '10']], null, 'lines.0.unit_price'],
    'price with five decimals' => [[['1', '1.00001', '10']], null, 'lines.0.unit_price'],
    'quantity in words' => [[['1', '5', '10'], ['two', '5', '10']], null, 'lines.1.quantity'],
    'quantity below zero' => [[['-1', '5', '10']], null, 'lines.0.quantity'],
    'line discount above the line' => [[['1', '5', '10', new DocumentDiscount(DiscountType::Amount, '5.01')]], null, 'lines.0.discount_value'],
    'percentage above 100' => [[['1', '5', '10', new DocumentDiscount(DiscountType::Percent, '100.01')]], null, 'lines.0.discount_value'],
    'document discount above the lines' => [[['1', '5', '10']], new DocumentDiscount(DiscountType::Amount, '6'), 'discount_value'],
    'discount with cents in a currency without' => [[['1', '5', '10']], new DocumentDiscount(DiscountType::Amount, '1.50'), 'discount_value', 'JPY'],
    'amount too large to store' => [[['999999', '99999999999999', '10']], null, 'lines.0.unit_price'],
]);

it('allocates an amount to the last cent', function (string $amount, array $weights, array $expected) {
    $shares = Money::of($amount)->allocate(array_map(fn (string $weight): Money => Money::of($weight), $weights), Currency::of('AUD'));

    expect(array_map(fn (Money $share): string => $share->storageValue(), $shares))->toBe($expected);
})->with([
    'thirds' => ['100', ['1', '1', '1'], ['33.3400', '33.3300', '33.3300']],
    'the largest remainder first' => ['0.05', ['1', '2', '4'], ['0.0100', '0.0100', '0.0300']],
    'nothing for a weight of zero' => ['10', ['0', '5'], ['0.0000', '10.0000']],
    'nothing to share' => ['0', ['0', '0'], ['0.0000', '0.0000']],
]);
