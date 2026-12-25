<?php

namespace App\Modules\Platform\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `platform.business`: the legal details printed on documents
 * (DES-0002 "Phase 1 settings groups").
 *
 * Business identifiers are a labelled list, so the core has no
 * country-specific fields such as an ABN or a VAT number (ADR-0004 section 3).
 *
 * @phpstan-type Address array{lines: list<string>, locality: string|null, region: string|null, postcode: string|null, country: string|null}
 * @phpstan-type Identifier array{label: string, value: string, show_on_documents: bool}
 */
final class BusinessSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    public const int NAME_MAX = 255;

    public const int ADDRESS_LINES_MAX = 3;

    public const int ADDRESS_LINE_MAX = 255;

    public const int LOCALITY_MAX = 100;

    public const int POSTCODE_MAX = 20;

    public const int PHONE_MAX = 50;

    public const int EMAIL_MAX = 254;

    public const int WEBSITE_MAX = 255;

    public const int IDENTIFIERS_MAX = 10;

    public const int IDENTIFIER_LABEL_MAX = 50;

    public const int IDENTIFIER_VALUE_MAX = 100;

    /**
     * @param  Address  $address
     * @param  list<Identifier>  $identifiers
     */
    public function __construct(
        public readonly ?string $legal_name,
        public readonly ?string $trading_name,
        public readonly array $address,
        public readonly ?string $phone,
        public readonly ?string $email,
        public readonly ?string $website,
        public readonly array $identifiers,
    ) {}

    public static function group(): string
    {
        return 'platform.business';
    }

    public static function defaults(): array
    {
        return [
            'legal_name' => null,
            'trading_name' => null,
            'address' => [
                'lines' => [],
                'locality' => null,
                'region' => null,
                'postcode' => null,
                'country' => null,
            ],
            'phone' => null,
            'email' => null,
            'website' => null,
            'identifiers' => [],
        ];
    }

    public static function rules(): array
    {
        return [
            'legal_name' => ['nullable', 'string', 'max:'.self::NAME_MAX],
            'trading_name' => ['nullable', 'string', 'max:'.self::NAME_MAX],
            'address' => ['array:lines,locality,region,postcode,country'],
            'address.lines' => ['array', 'list', 'max:'.self::ADDRESS_LINES_MAX],
            'address.lines.*' => ['string', 'max:'.self::ADDRESS_LINE_MAX],
            'address.locality' => ['nullable', 'string', 'max:'.self::LOCALITY_MAX],
            'address.region' => ['nullable', 'string', 'max:'.self::LOCALITY_MAX],
            'address.postcode' => ['nullable', 'string', 'max:'.self::POSTCODE_MAX],
            'address.country' => ['nullable', 'string', 'size:2', 'regex:/^[A-Z]{2}$/'],
            'phone' => ['nullable', 'string', 'max:'.self::PHONE_MAX],
            'email' => ['nullable', 'string', 'email', 'max:'.self::EMAIL_MAX],
            'website' => ['nullable', 'string', 'url:http,https', 'max:'.self::WEBSITE_MAX],
            'identifiers' => ['array', 'list', 'max:'.self::IDENTIFIERS_MAX],
            'identifiers.*' => ['array:label,value,show_on_documents'],
            'identifiers.*.label' => ['required', 'string', 'max:'.self::IDENTIFIER_LABEL_MAX],
            'identifiers.*.value' => ['required', 'string', 'max:'.self::IDENTIFIER_VALUE_MAX],
            'identifiers.*.show_on_documents' => ['required', 'boolean'],
        ];
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];
        $address = self::arrayValue($values['address']);
        $identifiers = [];

        foreach (self::arrayValue($values['identifiers']) as $identifier) {
            if (! is_array($identifier) || ! is_string($identifier['label'] ?? null) || ! is_string($identifier['value'] ?? null)) {
                continue;
            }

            $identifiers[] = [
                'label' => $identifier['label'],
                'value' => $identifier['value'],
                'show_on_documents' => self::boolValue($identifier['show_on_documents'] ?? null, true),
            ];
        }

        return new self(
            legal_name: self::nullableString($values['legal_name']),
            trading_name: self::nullableString($values['trading_name']),
            address: [
                'lines' => self::stringList($address['lines'] ?? []),
                'locality' => self::nullableString($address['locality'] ?? null),
                'region' => self::nullableString($address['region'] ?? null),
                'postcode' => self::nullableString($address['postcode'] ?? null),
                'country' => self::nullableString($address['country'] ?? null),
            ],
            phone: self::nullableString($values['phone']),
            email: self::nullableString($values['email']),
            website: self::nullableString($values['website']),
            identifiers: $identifiers,
        );
    }

    public function toArray(): array
    {
        return [
            'legal_name' => $this->legal_name,
            'trading_name' => $this->trading_name,
            'address' => $this->address,
            'phone' => $this->phone,
            'email' => $this->email,
            'website' => $this->website,
            'identifiers' => $this->identifiers,
        ];
    }

    /**
     * How a customer reaches the business, for the pages they open from a link.
     *
     * @return array{phone: string|null, email: string|null}
     */
    public function contact(): array
    {
        return ['phone' => $this->phone, 'email' => $this->email];
    }

    /**
     * The identifiers to print on quotes and invoices.
     *
     * @return list<Identifier>
     */
    public function documentIdentifiers(): array
    {
        return array_values(array_filter($this->identifiers, fn (array $identifier): bool => $identifier['show_on_documents']));
    }
}
