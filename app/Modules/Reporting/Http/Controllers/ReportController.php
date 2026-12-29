<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Reporting\Actions\ExportReport;
use App\Modules\Reporting\Data\ReportRow;
use App\Modules\Reporting\Data\ReportTable;
use App\Modules\Reporting\Enums\PeriodChoice;
use App\Modules\Reporting\Enums\ReportFormat;
use App\Modules\Reporting\Enums\ReportType;
use App\Modules\Reporting\Http\Requests\ReportRequest;
use App\Modules\Reporting\Models\AdSpend;
use App\Modules\Reporting\Queries\Reports;
use App\Modules\Reporting\Queries\ReportText;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The reports page and its files (DES-0024, #62, #63). `ReportRequest`
 * decides who may open a report.
 */
class ReportController extends Controller
{
    public function show(
        ReportRequest $request,
        #[CurrentUser] User $user,
        Reports $reports,
        ReportText $text,
        Clock $clock,
        ReportType $report = ReportType::Sales,
    ): InertiaResponse {
        $made = $reports->make($report, $user, $request->period($clock));

        return Inertia::render('reporting/report', [
            'report' => ['type' => $report->value, 'label' => $report->label()],
            'reports' => $reports->links(),
            'period' => [
                'choice' => $request->choice()->value,
                'from' => $made->period->firstDay,
                'to' => $made->period->lastDay,
                'label' => $text->period($made->period),
                'before' => $text->period($made->periodBefore),
            ],
            'periods' => PeriodChoice::options(),
            'total' => $made->total->toArray(),
            'before' => $made->before->toArray(),
            'tables' => array_map(fn (ReportTable $table): array => [
                'key' => $table->by->value,
                'label' => $table->by->label(),
                'nameLabel' => $table->by->nameLabel(),
                'rows' => array_map(fn (ReportRow $row): array => $row->toArray(), $table->rows),
            ], $made->tables),
            'canViewAdSpend' => $user->can(AdSpend::VIEW_PERMISSION),
            // The report shows none to somebody who sees only some of the deals.
            'showsAdSpend' => $reports->showsAdSpend($user),
            'canExport' => $user->can(Reports::EXPORT_PERMISSION),
        ]);
    }

    public function export(
        ReportRequest $request,
        #[CurrentUser] User $user,
        ExportReport $exportReport,
        Clock $clock,
        ReportType $report,
        ReportFormat $format,
    ): Response {
        return $exportReport->handle($user, $report, $request->period($clock), $format);
    }
}
