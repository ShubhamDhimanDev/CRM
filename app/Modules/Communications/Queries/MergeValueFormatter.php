<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Contracts\MergeFieldProviderRegistry;
use App\Modules\Communications\Data\MergeField;
use App\Modules\Communications\Enums\MergeFieldType;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Writes the value of a merge field the way the business writes it (DES-0008
 * "Rendering"): its date and time format, timezone and currency.
 *
 * @phpstan-import-type MergeValue from MergeFieldProviderRegistry
 */
class MergeValueFormatter
{
    public function __construct(
        private readonly Settings $settings,
        private readonly MoneyFormatter $money,
    ) {}

    /**
     * @param  MergeValue  $value
     * @return string Plain text; empty when there is no value
     *
     * @throws InvalidArgumentException when the value does not fit the type of the field
     */
    public function format(MergeField $field, string|Money|DateTimeInterface|null $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $regional = $this->settings->get(RegionalSettings::class);
        $date = $regional->date_format->phpFormat();

        return match (true) {
            $value instanceof Money && $field->type === MergeFieldType::Money => $this->amount($value, $regional),
            $value instanceof DateTimeInterface && $field->type === MergeFieldType::Date => CarbonImmutable::instance($value)->setTimezone($regional->timezone)->format($date),
            $value instanceof DateTimeInterface && $field->type === MergeFieldType::DateTime => CarbonImmutable::instance($value)->setTimezone($regional->timezone)->format($date.' '.$regional->time_format->phpFormat()),
            is_string($value) && $field->type === MergeFieldType::Date => CarbonImmutable::createFromFormat('!Y-m-d', $value)?->format($date) ?? throw $this->mismatch($field),
            is_string($value) && in_array($field->type, [MergeFieldType::Text, MergeFieldType::Url], true) => trim($value),
            default => throw $this->mismatch($field),
        };
    }

    /**
     * A preview also works before the install has a currency.
     */
    private function amount(Money $amount, RegionalSettings $regional): string
    {
        return $regional->currency === null ? $amount->toDecimalString(2) : $this->money->format($amount);
    }

    private function mismatch(MergeField $field): InvalidArgumentException
    {
        return new InvalidArgumentException("The value of merge field [{$field->key}] does not fit its type [{$field->type->value}].");
    }
}
