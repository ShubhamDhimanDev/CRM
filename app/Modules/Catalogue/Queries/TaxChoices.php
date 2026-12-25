<?php

namespace App\Modules\Catalogue\Queries;

use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\TaxSettings;

/**
 * What a quote or invoice says about tax on a page.
 */
class TaxChoices
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * What the tax is called, such as "GST".
     */
    public function label(): string
    {
        return $this->settings->get(TaxSettings::class)->tax_label;
    }

    /**
     * The tax rates a line can take: the active ones and those the lines
     * keep.
     *
     * @param  array<array-key, string>  $usedKeys
     * @return array{label: string, defaultRateKey: string, rates: list<array{key: string, name: string, percent: string, archived: bool}>}
     */
    public function forLines(array $usedKeys): array
    {
        $tax = $this->settings->get(TaxSettings::class);

        return [
            'label' => $tax->tax_label,
            'defaultRateKey' => $tax->default_rate_key,
            'rates' => array_values(array_filter($tax->rates, fn (array $rate): bool => ! $rate['archived'] || in_array($rate['key'], $usedKeys, true))),
        ];
    }
}
