<?php

namespace App\Modules\Payments\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;
use App\Modules\Platform\Data\Money;

/**
 * Group `payments.online` (DES-0011 V11): whether a customer may pay a part
 * of an invoice online, and how much at least.
 */
final class OnlinePaymentSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    private const string AMOUNT = '/^\d{1,15}(\.\d{1,4})?$/D';

    /**
     * @param  string|null  $minimum_partial_amount  A plain decimal; null for the gateway's own minimum
     */
    public function __construct(
        public readonly bool $allow_partial,
        public readonly ?string $minimum_partial_amount,
    ) {}

    public static function group(): string
    {
        return 'payments.online';
    }

    public static function defaults(): array
    {
        return ['allow_partial' => true, 'minimum_partial_amount' => null];
    }

    public static function rules(): array
    {
        return [
            'allow_partial' => ['required', 'boolean'],
            'minimum_partial_amount' => ['nullable', 'string', 'regex:'.self::AMOUNT],
        ];
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];
        $minimum = self::nullableString($values['minimum_partial_amount']);

        return new self(
            self::boolValue($values['allow_partial'], true),
            $minimum !== null && preg_match(self::AMOUNT, $minimum) === 1 ? $minimum : null,
        );
    }

    public function toArray(): array
    {
        return ['allow_partial' => $this->allow_partial, 'minimum_partial_amount' => $this->minimum_partial_amount];
    }

    public function minimumPart(): Money
    {
        return is_numeric($this->minimum_partial_amount) ? Money::of($this->minimum_partial_amount) : Money::zero();
    }
}
