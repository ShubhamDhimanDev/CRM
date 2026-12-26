<?php

namespace App\Modules\Scheduling\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `scheduling.windows` (DES-0010 B2, B4): how long a booking window is,
 * how many jobs a technician takes in one, how many windows one booking can
 * have, how long before its start a window can still be booked, and the days
 * on which nothing can be booked (`Y-m-d`).
 */
final class BookingWindowsSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    public const int LENGTH_MIN = 15;

    public const int LENGTH_MAX = 720;

    public const int CAPACITY_MAX = 20;

    public const int WINDOWS_MAX = 24;

    /**
     * Thirty days.
     */
    public const int LEAD_TIME_MAX = 43200;

    public const int CLOSED_DATES_MAX = 366;

    /**
     * @param  list<string>  $closed_dates  Sorted
     */
    public function __construct(
        public readonly int $length_minutes,
        public readonly int $capacity_per_technician,
        public readonly int $max_windows_per_booking,
        public readonly int $lead_time_minutes,
        public readonly array $closed_dates,
    ) {}

    public static function group(): string
    {
        return 'scheduling.windows';
    }

    public static function defaults(): array
    {
        return [
            'length_minutes' => 120,
            'capacity_per_technician' => 1,
            'max_windows_per_booking' => 4,
            'lead_time_minutes' => 60,
            'closed_dates' => [],
        ];
    }

    public static function rules(): array
    {
        return [
            'length_minutes' => ['required', 'integer', 'between:'.self::LENGTH_MIN.','.self::LENGTH_MAX],
            'capacity_per_technician' => ['required', 'integer', 'between:1,'.self::CAPACITY_MAX],
            'max_windows_per_booking' => ['required', 'integer', 'between:1,'.self::WINDOWS_MAX],
            'lead_time_minutes' => ['required', 'integer', 'between:0,'.self::LEAD_TIME_MAX],
            'closed_dates' => ['present', 'list', 'max:'.self::CLOSED_DATES_MAX],
            'closed_dates.*' => ['required', 'date_format:Y-m-d', 'distinct'],
        ];
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];
        $dates = array_filter(self::arrayValue($values['closed_dates']), fn (mixed $date): bool => is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1);
        $dates = array_values(array_unique($dates));
        sort($dates);

        return new self(
            self::between($values['length_minutes'], self::LENGTH_MIN, self::LENGTH_MAX, 120),
            self::between($values['capacity_per_technician'], 1, self::CAPACITY_MAX, 1),
            self::between($values['max_windows_per_booking'], 1, self::WINDOWS_MAX, 4),
            self::between($values['lead_time_minutes'], 0, self::LEAD_TIME_MAX, 60),
            $dates,
        );
    }

    public function toArray(): array
    {
        return [
            'length_minutes' => $this->length_minutes,
            'capacity_per_technician' => $this->capacity_per_technician,
            'max_windows_per_booking' => $this->max_windows_per_booking,
            'lead_time_minutes' => $this->lead_time_minutes,
            'closed_dates' => $this->closed_dates,
        ];
    }

    private static function between(mixed $value, int $min, int $max, int $default): int
    {
        $number = self::intValue($value, $default);

        return $number >= $min && $number <= $max ? $number : $default;
    }
}
