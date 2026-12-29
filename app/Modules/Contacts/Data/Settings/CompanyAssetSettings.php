<?php

namespace App\Modules\Contacts\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `contacts.company_assets` (DES-0026): what the install calls the
 * things a company owns, such as "Vehicle", and what tells them apart, such
 * as "Registration".
 */
final class CompanyAssetSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    public const int LABEL_MAX = 50;

    public function __construct(
        public readonly string $singular,
        public readonly string $plural,
        public readonly string $identifier,
    ) {}

    public static function group(): string
    {
        return 'contacts.company_assets';
    }

    public static function defaults(): array
    {
        return ['singular' => 'Asset', 'plural' => 'Assets', 'identifier' => 'Reference'];
    }

    public static function rules(): array
    {
        return array_fill_keys(['singular', 'plural', 'identifier'], ['required', 'string', 'max:'.self::LABEL_MAX]);
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];

        return new self(
            singular: self::stringValue($values['singular'], 'Asset'),
            plural: self::stringValue($values['plural'], 'Assets'),
            identifier: self::stringValue($values['identifier'], 'Reference'),
        );
    }

    /**
     * @return array{singular: string, plural: string, identifier: string}
     */
    public function toArray(): array
    {
        return ['singular' => $this->singular, 'plural' => $this->plural, 'identifier' => $this->identifier];
    }
}
