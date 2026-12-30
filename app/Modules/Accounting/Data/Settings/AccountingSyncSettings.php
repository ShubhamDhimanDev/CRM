<?php

namespace App\Modules\Accounting\Data\Settings;

use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;
use Illuminate\Validation\Rule;

/**
 * Group `accounting.sync` (DES-0035): whether invoices go to the accounting
 * system, from which day on, and into which accounts and tax rates.
 *
 * The accounts belong to one organisation there. When another one is
 * connected, nothing is sent until the settings are saved for it.
 */
final class AccountingSyncSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    /**
     * @param  string|null  $organisation_id  The organisation the choices were made for
     * @param  string|null  $sync_from  `Y-m-d`; invoices issued before are never sent
     * @param  string|null  $payment_account  For every way of paying without its own
     * @param  array<string, string>  $payment_accounts  Payment method => account
     * @param  array<string, string>  $tax_rates  Key of a rate in `platform.tax` => tax rate there
     */
    public function __construct(
        public readonly bool $enabled,
        public readonly ?string $organisation_id,
        public readonly ?string $sync_from,
        public readonly ?string $sales_account,
        public readonly ?string $payment_account,
        public readonly array $payment_accounts,
        public readonly array $tax_rates,
    ) {}

    public static function group(): string
    {
        return 'accounting.sync';
    }

    public static function defaults(): array
    {
        return [
            'enabled' => false,
            'organisation_id' => null,
            'sync_from' => null,
            'sales_account' => null,
            'payment_account' => null,
            'payment_accounts' => [],
            'tax_rates' => [],
        ];
    }

    public static function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'organisation_id' => ['nullable', 'required_if_accepted:enabled', 'string', 'max:64'],
            'sync_from' => ['nullable', 'required_if_accepted:enabled', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'sales_account' => ['nullable', 'required_if_accepted:enabled', 'string', 'max:64'],
            'payment_account' => ['nullable', 'required_if_accepted:enabled', 'string', 'max:64'],
            'payment_accounts' => ['present', Rule::array(array_column(PaymentMethod::cases(), 'value'))],
            'payment_accounts.*' => ['nullable', 'string', 'max:64'],
            'tax_rates' => ['present', 'array', 'max:100'],
            'tax_rates.*' => ['nullable', 'string', 'max:64'],
        ];
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];

        return new self(
            self::boolValue($values['enabled'], false),
            self::nullableString($values['organisation_id']),
            self::nullableString($values['sync_from']),
            self::nullableString($values['sales_account']),
            self::nullableString($values['payment_account']),
            self::map($values['payment_accounts']),
            self::map($values['tax_rates']),
        );
    }

    public function toArray(): array
    {
        return [
            'enabled' => $this->enabled,
            'organisation_id' => $this->organisation_id,
            'sync_from' => $this->sync_from,
            'sales_account' => $this->sales_account,
            'payment_account' => $this->payment_account,
            'payment_accounts' => $this->payment_accounts,
            'tax_rates' => $this->tax_rates,
        ];
    }

    public function accountFor(PaymentMethod $method): ?string
    {
        return $this->payment_accounts[$method->value] ?? $this->payment_account;
    }

    /**
     * @return array<string, string>
     */
    private static function map(mixed $values): array
    {
        return array_filter(self::arrayValue($values), fn (mixed $value, int|string $key): bool => is_string($key) && is_string($value) && $value !== '', ARRAY_FILTER_USE_BOTH);
    }
}
