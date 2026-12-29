<?php

namespace App\Modules\Reporting\Data;

use App\Modules\Reporting\Enums\ReportType;

/**
 * A finished report: the page, the CSV file, the PDF and the email all show
 * this one.
 */
final readonly class Report
{
    /**
     * @param  ReportRow  $before  The totals of the period before, to compare with
     * @param  list<ReportTable>  $tables
     */
    public function __construct(
        public ReportType $type,
        public ReportPeriod $period,
        public ReportPeriod $periodBefore,
        public ReportRow $total,
        public ReportRow $before,
        public array $tables,
    ) {}

    /**
     * Whether there is ad spend to show, in this period or the one before.
     */
    public function hasAds(): bool
    {
        return $this->total->ads !== null || $this->before->ads !== null;
    }
}
