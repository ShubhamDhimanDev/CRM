<?php

namespace App\Modules\Platform\Queries;

use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\DocumentData;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Data\Settings\RegionalSettings;

/**
 * What the sample PDF of the document settings prints: made-up lines that
 * show the paper, the header, the colours and the footer. It leaves tax out,
 * because it is no example of a quote or invoice.
 */
class SampleDocument
{
    public const string KEY = 'platform.sample';

    public function __construct(
        private readonly Settings $settings,
        private readonly MoneyFormatter $formatter,
    ) {}

    public function data(): DocumentData
    {
        $first = Money::of('120.00');
        $second = Money::of('75.00');
        $total = $this->amount($first->plus($second)->plus($second));

        return new DocumentData(
            title: __('Sample document'),
            number: __('Not a real document'),
            view: [
                'pricesIncludeTax' => false,
                'taxes' => [],
                'lines' => [
                    $this->line(__('Example of a service'), '1', $first, $first),
                    $this->line(__('Example of a product'), '2', $second, $second->plus($second)),
                ],
                'totals' => ['subtotal' => $total, 'discount' => null, 'net' => null, 'total' => $total],
            ],
        );
    }

    /**
     * @return array{description: string, sku: null, quantity: string, unitPrice: string, tax: string, amount: string, discount: null}
     */
    private function line(string $description, string $quantity, Money $price, Money $amount): array
    {
        return [
            'description' => $description,
            'sku' => null,
            'quantity' => $quantity,
            'unitPrice' => $this->amount($price),
            'tax' => '-',
            'amount' => $this->amount($amount),
            'discount' => null,
        ];
    }

    /**
     * Without a currency sign while the install has no currency yet.
     */
    private function amount(Money $money): string
    {
        return $this->settings->get(RegionalSettings::class)->currency === null
            ? $money->toDecimalString(2)
            : $this->formatter->format($money);
    }
}
