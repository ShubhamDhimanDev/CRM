<?php

namespace App\Modules\Pipelines\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `pipelines.labels` (DES-0007 "Settings groups"): what the install
 * calls a deal, for example "Lead"/"Leads" in the mobile-service pack.
 * Defaults "Deal"/"Deals".
 */
final class PipelineLabelsSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    public const int LABEL_MAX = 50;

    public function __construct(
        public readonly string $singular,
        public readonly string $plural,
    ) {}

    public static function group(): string
    {
        return 'pipelines.labels';
    }

    public static function defaults(): array
    {
        return [
            'singular' => 'Deal',
            'plural' => 'Deals',
        ];
    }

    public static function rules(): array
    {
        return [
            'singular' => ['required', 'string', 'max:'.self::LABEL_MAX],
            'plural' => ['required', 'string', 'max:'.self::LABEL_MAX],
        ];
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];

        return new self(
            singular: self::stringValue($values['singular'], 'Deal'),
            plural: self::stringValue($values['plural'], 'Deals'),
        );
    }

    public function toArray(): array
    {
        return [
            'singular' => $this->singular,
            'plural' => $this->plural,
        ];
    }
}
