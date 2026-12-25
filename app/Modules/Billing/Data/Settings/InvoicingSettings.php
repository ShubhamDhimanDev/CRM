<?php

namespace App\Modules\Billing\Data\Settings;

use App\Modules\Billing\Enums\InvoiceAutoMode;
use App\Modules\Billing\Enums\InvoiceTrigger;
use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;
use Illuminate\Validation\Rule;

/**
 * Group `billing.invoicing` (DES-0011 V1, V2): when the CRM makes an invoice
 * by itself and what it does with it.
 */
final class InvoicingSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    public function __construct(
        public readonly InvoiceTrigger $trigger,
        public readonly InvoiceAutoMode $auto_mode,
    ) {}

    public static function group(): string
    {
        return 'billing.invoicing';
    }

    public static function defaults(): array
    {
        return ['trigger' => InvoiceTrigger::DealWon->value, 'auto_mode' => InvoiceAutoMode::Draft->value];
    }

    public static function rules(): array
    {
        return [
            'trigger' => ['required', Rule::enum(InvoiceTrigger::class)],
            'auto_mode' => ['required', Rule::enum(InvoiceAutoMode::class)],
        ];
    }

    /**
     * A value this version does not know makes no invoices and sends none.
     */
    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];

        return new self(
            InvoiceTrigger::tryFrom(self::stringValue($values['trigger'], '')) ?? InvoiceTrigger::Manual,
            InvoiceAutoMode::tryFrom(self::stringValue($values['auto_mode'], '')) ?? InvoiceAutoMode::Draft,
        );
    }

    public function toArray(): array
    {
        return ['trigger' => $this->trigger->value, 'auto_mode' => $this->auto_mode->value];
    }
}
