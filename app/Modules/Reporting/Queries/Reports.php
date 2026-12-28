<?php

namespace App\Modules\Reporting\Queries;

use App\Models\User;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\RecordVisibility;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Reporting\Data\Report;
use App\Modules\Reporting\Data\ReportPeriod;
use App\Modules\Reporting\Data\ReportTable;
use App\Modules\Reporting\Enums\Breakdown;
use App\Modules\Reporting\Enums\ReportType;

/**
 * Makes the reports (DES-0024, #62, #63), each from the deals its reader may
 * see. The caller checks `isAllowed()` first.
 */
class Reports
{
    public const string VIEW_PERMISSION = 'reporting.report.view';

    public const string EXPORT_PERMISSION = 'reporting.report.export';

    public function __construct(
        private readonly DealBreakdown $figures,
        private readonly RecordVisibility $visibility,
        private readonly Settings $settings,
    ) {}

    /**
     * A report of deals is empty for somebody who sees none, so they get none.
     */
    public function isAllowed(User $user): bool
    {
        return $user->can(self::VIEW_PERMISSION) && $this->visibility->permits($user, Deal::VIEW_PERMISSION);
    }

    public function make(ReportType $type, User $user, ReportPeriod $period): Report
    {
        $before = $period->before(Clock::fromSettings($this->settings));

        return new Report(
            type: $type,
            period: $period,
            periodBefore: $before,
            total: $this->figures->total($user, $period, __('This period')),
            before: $this->figures->total($user, $before, __('Period before')),
            tables: array_map(fn (Breakdown $by): ReportTable => new ReportTable($by, $this->figures->by($by, $user, $period)), $type->breakdowns()),
        );
    }
}
