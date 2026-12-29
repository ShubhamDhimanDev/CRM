<?php

namespace App\Modules\Catalogue\Queries;

use App\Modules\Catalogue\Data\DocumentTaxRate;
use App\Modules\Catalogue\Data\DocumentTaxTotal;
use App\Modules\Catalogue\Data\PrintableLine;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Locale;
use NumberFormatter;

/**
 * Writes the lines, amounts, days and addressee of a quote or invoice the way
 * the business writes them, for the PDF and the customer's page. The view
 * `documents.partials.lines` prints `content()`.
 */
class DocumentFormatter
{
    public function __construct(
        private readonly Settings $settings,
        private readonly MoneyFormatter $money,
    ) {}

    /**
     * @param  list<PrintableLine>  $lines
     * @param  string|null  $promotion  The promotion the discount on the whole document comes from
     * @return array{lines: list<array{description: string, sku: string|null, quantity: string, unitPrice: string, tax: string, amount: string, discount: string|null, promotion: string|null}>, totals: array{subtotal: string, discount: string|null, promotion: string|null, net: string|null, total: string}, taxes: list<array{label: string, amount: string}>, pricesIncludeTax: bool}
     */
    public function content(array $lines, Currency $currency, bool $pricesIncludeTax, Money $subtotal, Money $discountTotal, Money $netTotal, Money $total, ?string $promotion = null): array
    {
        $regional = $this->settings->get(RegionalSettings::class);
        $hasDiscount = ! $discountTotal->isZero();

        return [
            'lines' => array_map(fn (PrintableLine $line): array => $this->line($line, $currency, $regional), $lines),
            'totals' => [
                'subtotal' => $this->money->format($subtotal),
                'discount' => $hasDiscount ? $this->money->format(Money::zero()->minus($discountTotal)) : null,
                'promotion' => $hasDiscount ? $promotion : null,
                'net' => $hasDiscount && ! $pricesIncludeTax ? $this->money->format($netTotal) : null,
                'total' => $this->money->format($total),
            ],
            'taxes' => array_map(fn (DocumentTaxTotal $tax): array => [
                'label' => $this->taxLabel($tax->rate),
                'amount' => $this->money->format($tax->tax),
            ], DocumentTaxTotal::ofLines($lines)),
            'pricesIncludeTax' => $pricesIncludeTax,
        ];
    }

    /**
     * A stored day the way the business writes dates.
     */
    public function day(?string $day): ?string
    {
        $date = $day === null ? null : CarbonImmutable::createFromFormat('!Y-m-d', substr($day, 0, 10));

        return $date?->format($this->settings->get(RegionalSettings::class)->date_format->phpFormat());
    }

    /**
     * A tax rate with its percentage, for example `GST (10%)`.
     */
    public function taxLabel(DocumentTaxRate $rate): string
    {
        return "{$rate->name} ({$this->number($rate->percent, $this->settings->get(RegionalSettings::class))}%)";
    }

    /**
     * The days that are known, with their labels.
     *
     * @param  array<string, string|null>  $days  Stored days by label
     * @return list<array{label: string, value: string}>
     */
    public function days(array $days): array
    {
        $written = [];

        foreach ($days as $label => $day) {
            $date = $this->day($day);

            if ($date !== null) {
                $written[] = ['label' => $label, 'value' => $date];
            }
        }

        return $written;
    }

    /**
     * Name, address, email and phone of the customer, one line each.
     *
     * @param  array<array-key, mixed>  $customer  With the keys of a contact: `display_name`, `address_line1`, `address_line2`, `locality`, `region`, `postcode`, `country_code`, `email` and `phone`; for a company also `attention`, the person it is for
     * @return list<string>
     */
    public function addressee(array $customer): array
    {
        $text = fn (string $key): string => is_string($customer[$key] ?? null) ? trim($customer[$key]) : '';
        $country = $text('country_code') === '' ? '' : Locale::getDisplayRegion('-'.$text('country_code'), $this->settings->get(RegionalSettings::class)->locale);

        return array_values(array_filter([
            $text('display_name'),
            $text('attention') === '' ? '' : __('Attention: :name', ['name' => $text('attention')]),
            $text('address_line1'),
            $text('address_line2'),
            implode(' ', array_filter([$text('locality'), $text('region'), $text('postcode')], fn (string $part): bool => $part !== '')),
            is_string($country) ? $country : '',
            $text('email'),
            $text('phone'),
        ], fn (string $line): bool => $line !== ''));
    }

    /**
     * @return array{description: string, sku: string|null, quantity: string, unitPrice: string, tax: string, amount: string, discount: string|null, promotion: string|null}
     */
    private function line(PrintableLine $line, Currency $currency, RegionalSettings $regional): array
    {
        return [
            'description' => $line->description,
            'sku' => $line->sku,
            'quantity' => trim($this->number($line->quantity, $regional).' '.$line->unit),
            'unitPrice' => $this->unitPrice($line->unitPrice, $currency, $regional),
            'tax' => $this->number($line->taxRate->percent, $regional).'%',
            'amount' => $this->money->format($line->subtotal),
            'discount' => $line->discount->isZero() ? null : $this->money->format(Money::zero()->minus($line->discount)),
            'promotion' => $line->discount->isZero() ? null : $line->promotion,
        ];
    }

    /**
     * A price below the smallest coin, such as 0.125 per metre, prints in
     * full, so that quantity times price gives the amount.
     */
    private function unitPrice(Money $price, Currency $currency, RegionalSettings $regional): string
    {
        return $price->equals($price->rounded($currency))
            ? $this->money->format($price)
            : $this->number($price->storageValue(), $regional);
    }

    /**
     * A quantity or percentage as people write it, without needless zeros.
     *
     * @param  string  $value  A decimal string
     *
     * @throws InvalidArgumentException when it is none, instead of printing 0
     */
    private function number(string $value, RegionalSettings $regional): string
    {
        if (! is_numeric($value)) {
            throw new InvalidArgumentException("[{$value}] is not a number.");
        }

        $formatter = new NumberFormatter($regional->locale, NumberFormatter::DECIMAL);
        $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, 4);

        return (string) $formatter->format((float) $value);
    }
}
