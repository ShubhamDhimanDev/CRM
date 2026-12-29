<?php

namespace App\Modules\Scheduling\MergeFields;

use App\Modules\Communications\Contracts\MergeFieldProvider;
use App\Modules\Communications\Data\MergeField;
use App\Modules\Communications\Enums\MergeFieldType;
use App\Modules\Scheduling\Data\DueServices;
use InvalidArgumentException;

/**
 * The merge fields `service.*` (DES-0028): what is due for service and when.
 */
class ServiceMergeFields implements MergeFieldProvider
{
    public static function namespace(): string
    {
        return 'service';
    }

    public static function fields(): array
    {
        return [
            new MergeField('vehicles', 'What is due for service'),
            new MergeField('due_date', 'Day the first of them is due', MergeFieldType::Date),
            new MergeField('last_date', 'Day of its last service', MergeFieldType::Date),
        ];
    }

    public static function recordClass(): ?string
    {
        return DueServices::class;
    }

    public function values(?object $record): array
    {
        if (! $record instanceof DueServices) {
            throw new InvalidArgumentException('The merge fields [service] need DueServices.');
        }

        return [
            'vehicles' => $record->names(),
            'due_date' => $record->first()->due_on,
            'last_date' => $record->first()->serviced_on,
        ];
    }

    public function samples(): array
    {
        return [
            'vehicles' => 'ABC123, Toyota, HiLux',
            'due_date' => now()->addDays(14)->toDateString(),
            'last_date' => now()->addDays(14)->subMonths(6)->toDateString(),
        ];
    }
}
