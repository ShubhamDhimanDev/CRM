<?php

namespace App\Modules\Reporting\Data;

use App\Modules\Reporting\Enums\Breakdown;

/**
 * The figures of a report split by one thing, such as the source.
 */
final readonly class ReportTable
{
    /**
     * @param  list<ReportRow>  $rows
     */
    public function __construct(
        public Breakdown $by,
        public array $rows,
    ) {}

    public function hasAds(): bool
    {
        return array_any($this->rows, fn (ReportRow $row): bool => $row->ads !== null);
    }
}
