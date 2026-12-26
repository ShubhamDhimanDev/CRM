<?php

namespace App\Modules\Scheduling\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `scheduling.hours` (DES-0010): when jobs can be booked, for each day
 * of the week from Monday (1) to Sunday (7), in the install timezone. The
 * times of a closed day are kept, so opening it again brings them back.
 */
final class BusinessHoursSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    private const string TIME = '/^([01]\d|2[0-3]):[0-5]\d$/';

    private const string OPEN = '09:00';

    private const string CLOSE = '17:00';

    /**
     * @param  list<array{weekday: int, is_open: bool, open: string, close: string}>  $days  Monday first
     */
    public function __construct(public readonly array $days) {}

    public static function group(): string
    {
        return 'scheduling.hours';
    }

    public static function defaults(): array
    {
        return ['days' => array_map(fn (int $weekday): array => self::defaultDay($weekday), range(1, 7))];
    }

    public static function rules(): array
    {
        return [
            'days' => ['required', 'list', 'size:7'],
            'days.*.weekday' => ['required', 'integer', 'between:1,7', 'distinct'],
            'days.*.is_open' => ['required', 'boolean'],
            'days.*.open' => ['required', 'date_format:H:i'],
            'days.*.close' => ['required', 'date_format:H:i', 'after:days.*.open'],
        ];
    }

    public static function fromArray(array $values): static
    {
        $stored = [];

        foreach (self::arrayValue($values['days'] ?? null) as $day) {
            $day = self::arrayValue($day);
            $stored[self::intValue($day['weekday'] ?? null, 0)] = $day;
        }

        $days = [];

        foreach (range(1, 7) as $weekday) {
            $default = self::defaultDay($weekday);
            $day = $stored[$weekday] ?? $default;
            $open = self::time($day['open'] ?? null, self::OPEN);
            $close = self::time($day['close'] ?? null, self::CLOSE);
            $days[] = $open < $close
                ? ['weekday' => $weekday, 'is_open' => self::boolValue($day['is_open'] ?? null, $default['is_open']), 'open' => $open, 'close' => $close]
                : $default;
        }

        return new self($days);
    }

    public function toArray(): array
    {
        return ['days' => $this->days];
    }

    /**
     * The hours of a weekday, or null when it is closed.
     *
     * @param  int  $weekday  1 (Monday) to 7 (Sunday)
     * @return array{open: string, close: string}|null
     */
    public function on(int $weekday): ?array
    {
        $day = $this->days[$weekday - 1] ?? null;

        return $day === null || ! $day['is_open'] ? null : ['open' => $day['open'], 'close' => $day['close']];
    }

    private static function time(mixed $value, string $default): string
    {
        $time = self::stringValue($value, $default);

        return preg_match(self::TIME, $time) === 1 ? $time : $default;
    }

    /**
     * @return array{weekday: int, is_open: bool, open: string, close: string}
     */
    private static function defaultDay(int $weekday): array
    {
        return ['weekday' => $weekday, 'is_open' => $weekday <= 5, 'open' => self::OPEN, 'close' => self::CLOSE];
    }
}
