<?php

namespace App\Modules\Scheduling\MergeFields;

use App\Modules\Communications\Contracts\MergeFieldProvider;
use App\Modules\Communications\Data\MergeField;
use App\Modules\Communications\Enums\MergeFieldType;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Queries\BookingTimes;
use InvalidArgumentException;

/**
 * The merge fields `booking.*` (DES-0010 "Reminders"). The job notes are for
 * the technician only, so there is no field for them.
 */
class BookingMergeFields implements MergeFieldProvider
{
    public function __construct(private readonly BookingTimes $times) {}

    public static function namespace(): string
    {
        return 'booking';
    }

    public static function fields(): array
    {
        return [
            new MergeField('date', 'Day of the job', MergeFieldType::Date),
            new MergeField('window', 'Time window'),
            new MergeField('technician_first_name', 'First name of the technician'),
            new MergeField('arrival_time', 'Expected arrival, once the technician is on the way'),
            new MergeField('address', 'Address of the job'),
        ];
    }

    public static function recordClass(): ?string
    {
        return Booking::class;
    }

    public function values(?object $record): array
    {
        if (! $record instanceof Booking) {
            throw new InvalidArgumentException('The merge fields [booking] need a Booking.');
        }

        return [
            'date' => $record->local_date,
            'window' => $this->times->window($record->starts_at, $record->ends_at),
            'technician_first_name' => explode(' ', trim($record->technician->name))[0],
            'arrival_time' => $record->arrives_at === null ? null : $this->times->time($record->arrives_at),
            'address' => $record->address(),
        ];
    }

    public function samples(): array
    {
        $start = now()->toImmutable()->addDays(3)->startOfHour();

        return [
            'date' => $start->toDateString(),
            'window' => $this->times->window($start, $start->addHours(2)),
            'technician_first_name' => 'Alex',
            'arrival_time' => $this->times->time($start->addMinutes(30)),
            'address' => '12 Example Street, Exampletown 1234',
        ];
    }
}
