<?php

namespace App\Modules\Platform\Data;

use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use Locale;

/**
 * Who a document comes from: the business details in its header. A module can
 * store `toArray()` with an issued document and print it from there, so
 * later changes of the settings do not alter it (DES-0011 "Tax invoice
 * content").
 */
final readonly class DocumentSeller
{
    /**
     * @param  string  $name  The name customers know: trading, legal or brand name
     */
    private function __construct(
        public string $name,
        private BusinessSettings $business,
    ) {}

    public static function fromSettings(BusinessSettings $business, BrandSettings $brand): self
    {
        return new self($business->trading_name ?? $business->legal_name ?? $brand->name(), $business);
    }

    /**
     * @param  array<string, mixed>  $values  What `toArray()` gave
     */
    public static function fromArray(array $values): self
    {
        $name = $values['name'] ?? null;

        return new self(is_string($name) ? $name : '', BusinessSettings::fromArray($values));
    }

    /**
     * Only what documents print: hidden identifiers are left out.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['name' => $this->name, ...$this->business->toArray(), 'identifiers' => $this->business->documentIdentifiers()];
    }

    /**
     * The legal name, when it differs from the name above it.
     */
    public function legalName(): ?string
    {
        return $this->business->legal_name === $this->name ? null : $this->business->legal_name;
    }

    /**
     * The address, one line each.
     *
     * @param  string  $locale  For the name of the country
     * @return list<string>
     */
    public function addressLines(string $locale): array
    {
        $address = $this->business->address;
        $country = $address['country'] === null ? '' : Locale::getDisplayRegion('-'.$address['country'], $locale);

        $lines = [
            ...$address['lines'],
            implode(' ', array_filter([$address['locality'], $address['region'], $address['postcode']], fn (?string $part): bool => $part !== null)),
            is_string($country) ? $country : '',
        ];

        return array_values(array_filter($lines, fn (string $line): bool => $line !== ''));
    }

    /**
     * Phone, email and website, as far as they are known.
     *
     * @return list<string>
     */
    public function contactLines(): array
    {
        return array_values(array_filter([$this->business->phone, $this->business->email, $this->business->website], fn (?string $line): bool => $line !== null));
    }

    /**
     * For example an ABN or VAT number.
     *
     * @return list<array{label: string, value: string, show_on_documents: bool}>
     */
    public function identifiers(): array
    {
        return $this->business->documentIdentifiers();
    }
}
