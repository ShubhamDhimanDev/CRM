<?php

namespace App\Modules\Catalogue\Actions;

use App\Modules\Catalogue\Data\DocumentDiscount;
use App\Modules\Catalogue\Data\DocumentInput;
use App\Modules\Catalogue\Data\DocumentLineInput;
use App\Modules\Catalogue\Data\DocumentLineTotals;
use App\Modules\Catalogue\Data\DocumentTaxTotal;
use App\Modules\Catalogue\Data\DocumentTotals;
use App\Modules\Catalogue\Enums\DiscountType;
use App\Modules\Platform\Contracts\Concerns\MoneyRules;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Decimal;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Enums\TaxRounding;
use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The one place that works out the totals of quotes and invoices (DES-0009
 * "Calculation"); it reads and writes no data.
 *
 * Amounts are rounded once: each line after its discount, each share of the
 * document discount, and the tax per line or per rate. Every total is a sum
 * of those rounded parts, so the printed parts always add up (M6).
 */
class CalculateTotals
{
    use MoneyRules;

    /**
     * @throws ValidationException keyed `lines.<index>.<column>`, `discount_value` or `lines`
     */
    public function handle(DocumentInput $input): DocumentTotals
    {
        $this->validate($input);

        $currency = $input->currency;
        $subtotals = [];
        $discounts = [];
        $amounts = [];

        foreach ($input->lines as $index => $line) {
            $subtotal = $this->money($line->unitPrice)->times($this->decimal($line->quantity))->rounded($currency);
            $this->ensureStorable($subtotal, "lines.{$index}.unit_price");

            $subtotals[] = $subtotal;
            $discounts[] = $this->discount($line->discount, $subtotal, $currency, "lines.{$index}.discount_value");
            $amounts[] = $subtotal->minus($discounts[$index]);
        }

        $this->ensureStorable($this->sum($subtotals), 'lines');

        $documentDiscount = $this->discount($input->discount, $this->sum($amounts), $currency, 'discount_value');
        $shares = $documentDiscount->allocate($amounts, $currency);
        $amounts = array_map(fn (Money $amount, Money $share): Money => $amount->minus($share), $amounts, $shares);

        $groups = $this->linesByRate($input->lines);
        $lineTaxes = $this->lineTaxes($input, $amounts, $groups);
        $lines = [];

        foreach ($amounts as $index => $amount) {
            $tax = $lineTaxes[$index];

            $lines[] = new DocumentLineTotals(
                subtotal: $subtotals[$index],
                discount: $discounts[$index],
                documentDiscountShare: $shares[$index],
                net: $input->pricesIncludeTax ? $amount->minus($tax) : $amount,
                tax: $tax,
                total: $input->pricesIncludeTax ? $amount : $amount->plus($tax),
            );
        }

        $total = $this->sum(array_map(fn (DocumentLineTotals $line): Money => $line->total, $lines));
        $this->ensureStorable($total, 'lines');

        return new DocumentTotals(
            lines: $lines,
            taxes: array_map(fn (array $indexes): DocumentTaxTotal => new DocumentTaxTotal(
                rate: $input->lines[$indexes[0]]->taxRate,
                net: $this->sum(array_map(fn (int $index): Money => $lines[$index]->net, $indexes)),
                tax: $this->sum(array_map(fn (int $index): Money => $lines[$index]->tax, $indexes)),
            ), $groups),
            subtotal: $this->sum($subtotals),
            discountTotal: $this->sum($discounts)->plus($documentDiscount),
            netTotal: $this->sum(array_map(fn (DocumentLineTotals $line): Money => $line->net, $lines)),
            taxTotal: $this->sum($lineTaxes),
            total: $total,
        );
    }

    /**
     * @param  list<Money>  $amounts  Per line, after all discounts
     * @param  list<non-empty-list<int>>  $groups
     * @return array<int, Money> Per line index
     */
    private function lineTaxes(DocumentInput $input, array $amounts, array $groups): array
    {
        if ($input->rounding === TaxRounding::PerLine) {
            return array_map(fn (Money $amount, DocumentLineInput $line): Money => $this->tax($amount, $line->taxRate->percent, $input), $amounts, $input->lines);
        }

        $taxes = [];

        foreach ($groups as $indexes) {
            $groupAmounts = array_map(fn (int $index): Money => $amounts[$index], $indexes);
            $groupTax = $this->tax($this->sum($groupAmounts), $input->lines[$indexes[0]]->taxRate->percent, $input);

            foreach ($groupTax->allocate($groupAmounts, $input->currency) as $position => $share) {
                $taxes[$indexes[$position]] = $share;
            }
        }

        return $taxes;
    }

    /**
     * The tax on an amount, or the tax inside it when prices include tax.
     */
    private function tax(Money $amount, string $percent, DocumentInput $input): Money
    {
        $rate = new Decimal($this->decimal($percent));

        return $amount->portion($rate, $input->pricesIncludeTax ? $rate->add(100) : new Decimal(100), $input->currency);
    }

    /**
     * @throws ValidationException when the discount is larger than the amount
     */
    private function discount(?DocumentDiscount $discount, Money $amount, Currency $currency, string $field): Money
    {
        $money = match ($discount?->type) {
            null => Money::zero(),
            DiscountType::Percent => $amount->percent($this->decimal($discount->value))->rounded($currency),
            DiscountType::Amount => $this->money($discount->value),
        };

        if ($money->compare($amount) > 0) {
            throw ValidationException::withMessages([$field => __('The discount cannot be more than the amount it applies to.')]);
        }

        return $money;
    }

    /**
     * The line indexes of each tax rate, in the order the rates first appear.
     *
     * @param  list<DocumentLineInput>  $lines
     * @return list<non-empty-list<int>>
     */
    private function linesByRate(array $lines): array
    {
        $groups = [];

        foreach ($lines as $index => $line) {
            $percent = Money::of($this->decimal($line->taxRate->percent))->storageValue();
            $groups["{$line->taxRate->key}:{$percent}"][] = $index;
        }

        return array_values($groups);
    }

    /**
     * @throws ValidationException
     */
    private function validate(DocumentInput $input): void
    {
        $rules = ['discount_value' => $this->discountRules($input->discount, $input->currency)];
        $values = ['discount_value' => $input->discount?->value];
        $attributes = ['discount_value' => __('discount')];

        foreach ($input->lines as $index => $line) {
            $rules["lines.{$index}.quantity"] = ['required', ...$this->quantityRules()];
            $rules["lines.{$index}.unit_price"] = ['required', ...$this->priceRules()];
            $rules["lines.{$index}.discount_value"] = $this->discountRules($line->discount, $input->currency);
            $rules["lines.{$index}.tax_rate_percent"] = ['required', ...$this->percentRules()];

            $values['lines'][$index] = [
                'quantity' => $line->quantity,
                'unit_price' => $line->unitPrice,
                'discount_value' => $line->discount?->value,
                'tax_rate_percent' => $line->taxRate->percent,
            ];

            $attributes["lines.{$index}.quantity"] = __('quantity');
            $attributes["lines.{$index}.unit_price"] = __('unit price');
            $attributes["lines.{$index}.discount_value"] = __('discount');
            $attributes["lines.{$index}.tax_rate_percent"] = __('tax rate');
        }

        Validator::make($values, $rules, attributes: $attributes)->validate();
    }

    /**
     * @return list<string|Closure(string, mixed, Closure(string): mixed): void>
     */
    private function discountRules(?DocumentDiscount $discount, Currency $currency): array
    {
        return match ($discount?->type) {
            null => ['nullable'],
            DiscountType::Percent => ['required', ...$this->percentRules()],
            DiscountType::Amount => ['required', ...$this->amountRules($currency)],
        };
    }

    /**
     * @throws ValidationException when no money column could hold the amount
     */
    private function ensureStorable(Money $amount, string $field): void
    {
        if (! $amount->isStorable()) {
            throw ValidationException::withMessages([$field => __('The amount is too large.')]);
        }
    }

    /**
     * @param  array<int, Money>  $amounts
     */
    private function sum(array $amounts): Money
    {
        return array_reduce($amounts, fn (Money $sum, Money $amount): Money => $sum->plus($amount), Money::zero());
    }

    private function money(string $value): Money
    {
        return Money::of($this->decimal($value));
    }

    /**
     * @return numeric-string
     */
    private function decimal(string $value): string
    {
        return is_numeric($value) ? $value : throw new InvalidArgumentException("[{$value}] is not a decimal.");
    }
}
