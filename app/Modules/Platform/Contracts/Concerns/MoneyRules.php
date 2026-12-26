<?php

namespace App\Modules\Platform\Contracts\Concerns;

use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Decimal;
use Closure;

/**
 * Validation rules for prices, amounts, quantities and percentages (DES-0009
 * M3), used by Form Requests, importers and the totals calculator. Values
 * are plain decimal strings such as `1250.50`. Add `required` or `nullable`
 * yourself.
 */
trait MoneyRules
{
    /**
     * A unit or cost price: at least zero, up to four decimal places.
     *
     * @return list<string|Closure(string, mixed, Closure(string): mixed): void>
     */
    protected function priceRules(): array
    {
        return ['bail', 'string', function (string $attribute, mixed $value, Closure $fail): void {
            if ($this->plainDecimal($value, 15) === null) {
                $fail(__('Enter a price such as 12.50, with at most four decimal places.'));
            }
        }];
    }

    /**
     * An amount of money: at least zero, in whole minor units of the currency.
     *
     * @return list<string|Closure(string, mixed, Closure(string): mixed): void>
     */
    protected function amountRules(Currency $currency): array
    {
        return ['bail', 'string', function (string $attribute, mixed $value, Closure $fail) use ($currency): void {
            $amount = $this->plainDecimal($value, 15);

            if ($amount === null || $amount->round($currency->minorUnits())->compare($amount) !== 0) {
                $fail($currency->minorUnits() === 0
                    ? __('Enter a whole amount in :currency.', ['currency' => $currency->code])
                    : __('Enter an amount in :currency with at most :decimals decimal places.', ['currency' => $currency->code, 'decimals' => $currency->minorUnits()]));
            }
        }];
    }

    /**
     * A quantity above zero that fits `decimal(15, 4)`.
     *
     * @return list<string|Closure(string, mixed, Closure(string): mixed): void>
     */
    protected function quantityRules(): array
    {
        return ['bail', 'string', function (string $attribute, mixed $value, Closure $fail): void {
            $quantity = $this->plainDecimal($value, 11);

            if ($quantity === null || $quantity->compare(0) === 0) {
                $fail(__('Enter a quantity above zero, with at most four decimal places.'));
            }
        }];
    }

    /**
     * A percentage from 0 to 100 that fits `decimal(7, 4)`.
     *
     * @return list<string|Closure(string, mixed, Closure(string): mixed): void>
     */
    protected function percentRules(): array
    {
        return ['bail', 'string', function (string $attribute, mixed $value, Closure $fail): void {
            $percent = $this->plainDecimal($value, 3);

            if ($percent === null || $percent->compare(100) > 0) {
                $fail(__('Enter a percentage from 0 to 100, with at most four decimal places.'));
            }
        }];
    }

    /**
     * The value when it is an unsigned decimal of up to `$digits` whole
     * digits and four decimal places, else null.
     */
    private function plainDecimal(mixed $value, int $digits): ?Decimal
    {
        return is_string($value) && is_numeric($value) && preg_match("/^\d{1,{$digits}}(\.\d{1,4})?$/D", $value) === 1
            ? new Decimal($value)
            : null;
    }
}
