<?php

namespace App\Modules\Reporting\Enums;

/**
 * The reports people can open, export and get by email (DES-0024, #62, #63).
 */
enum ReportType: string
{
    case Sales = 'sales';
    case Sources = 'sources';

    public function label(): string
    {
        return match ($this) {
            self::Sales => __('Sales report'),
            self::Sources => __('Source report'),
        };
    }

    /**
     * The tables of the report, in order.
     *
     * @return list<Breakdown>
     */
    public function breakdowns(): array
    {
        return match ($this) {
            self::Sales => [Breakdown::Owner],
            self::Sources => [Breakdown::Source, Breakdown::Channel, Breakdown::Campaign],
        };
    }
}
