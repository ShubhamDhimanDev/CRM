<?php

namespace App\Modules\Reporting\Queries;

use App\Models\User;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\RecordVisibility;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Enums\VisibilityScope;
use App\Modules\Reporting\Data\AdFigures;
use App\Modules\Reporting\Data\AdSpendTotals;
use App\Modules\Reporting\Data\Report;
use App\Modules\Reporting\Data\ReportPeriod;
use App\Modules\Reporting\Data\ReportRow;
use App\Modules\Reporting\Data\ReportTable;
use App\Modules\Reporting\Enums\Breakdown;
use App\Modules\Reporting\Enums\ReportType;
use App\Modules\Reporting\Models\AdSpend;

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
        private readonly AdSpendInPeriod $adSpend,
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

    /**
     * Ad spend is of the whole business. Next to the leads of one person or
     * team it would say that those cost far too much.
     */
    public function showsAdSpend(User $user): bool
    {
        return $user->can(AdSpend::VIEW_PERMISSION) && $this->visibility->scopeFor($user, Deal::VIEW_PERMISSION) === VisibilityScope::All;
    }

    /**
     * The reports to choose from.
     *
     * @return list<array{type: string, label: string}>
     */
    public function links(): array
    {
        return array_map(fn (ReportType $type): array => ['type' => $type->value, 'label' => $type->label()], ReportType::cases());
    }

    public function make(ReportType $type, User $user, ReportPeriod $period): Report
    {
        $before = $period->before(Clock::fromSettings($this->settings));
        $withAds = array_any($type->breakdowns(), fn (Breakdown $by): bool => $by->hasAdSpend()) && $this->showsAdSpend($user);
        $spent = $withAds ? $this->adSpend->handle($period) : new AdSpendTotals;
        $spentBefore = $withAds ? $this->adSpend->handle($before) : new AdSpendTotals;

        return new Report(
            type: $type,
            period: $period,
            periodBefore: $before,
            total: $this->figures->total($user, $period, __('This period'))->withAds($this->adsOf($user, $period, $spent)),
            before: $this->figures->total($user, $before, __('Period before'))->withAds($this->adsOf($user, $before, $spentBefore)),
            tables: array_map(fn (Breakdown $by): ReportTable => new ReportTable($by, $this->figures->by($by, $user, $period, $spent)), $type->breakdowns()),
        );
    }

    /**
     * What the ads of all channels cost and brought in together.
     */
    private function adsOf(User $user, ReportPeriod $period, AdSpendTotals $spent): ?AdFigures
    {
        return $spent->by(Breakdown::Channel) === []
            ? null
            : ReportRow::together('', $this->figures->by(Breakdown::Channel, $user, $period, $spent))->ads;
    }
}
