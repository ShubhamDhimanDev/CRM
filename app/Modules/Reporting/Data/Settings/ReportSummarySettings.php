<?php

namespace App\Modules\Reporting\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;
use App\Modules\Reporting\Enums\SummaryFrequency;

/**
 * Group `reporting.summary` (DES-0024, #63): the report email. Off until
 * somebody switches it on, because an install may start with an Owner whose
 * address is a placeholder.
 */
final class ReportSummarySettings implements SettingsGroup
{
    use ReadsSettingsValues;

    private const string TIME = '/^([01]\d|2[0-3]):[0-5]\d$/';

    private const string SEND_AT_DEFAULT = '07:00';

    private const int MONDAY = 1;

    /**
     * @param  int  $weekday  ISO, 1 (Monday) to 7 (Sunday); only for a weekly email
     * @param  string  $send_at  `HH:MM` in the install timezone
     * @param  list<int>  $recipients  User ids; none means the Owners
     */
    public function __construct(
        public readonly bool $enabled,
        public readonly SummaryFrequency $frequency,
        public readonly int $weekday,
        public readonly string $send_at,
        public readonly array $recipients,
    ) {}

    public static function group(): string
    {
        return 'reporting.summary';
    }

    public static function defaults(): array
    {
        return [
            'enabled' => false,
            'frequency' => SummaryFrequency::Weekly->value,
            'weekday' => self::MONDAY,
            'send_at' => self::SEND_AT_DEFAULT,
            'recipients' => [],
        ];
    }

    public static function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'frequency' => ['required', 'string', 'in:'.implode(',', array_column(SummaryFrequency::cases(), 'value'))],
            'weekday' => ['required', 'integer', 'between:1,7'],
            'send_at' => ['required', 'string', 'regex:'.self::TIME],
            'recipients' => ['present', 'list', 'max:50'],
            'recipients.*' => ['integer', 'distinct', 'exists:users,id'],
        ];
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];
        $sendAt = self::stringValue($values['send_at'], self::SEND_AT_DEFAULT);
        $weekday = self::intValue($values['weekday'], self::MONDAY);

        return new self(
            self::boolValue($values['enabled'], false),
            SummaryFrequency::tryFrom(self::stringValue($values['frequency'], '')) ?? SummaryFrequency::Weekly,
            $weekday >= 1 && $weekday <= 7 ? $weekday : self::MONDAY,
            preg_match(self::TIME, $sendAt) === 1 ? $sendAt : self::SEND_AT_DEFAULT,
            self::intList($values['recipients']),
        );
    }

    public function toArray(): array
    {
        return [
            'enabled' => $this->enabled,
            'frequency' => $this->frequency->value,
            'weekday' => $this->weekday,
            'send_at' => $this->send_at,
            'recipients' => $this->recipients,
        ];
    }
}
