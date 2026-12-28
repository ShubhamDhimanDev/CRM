<?php

namespace App\Modules\Reporting\Actions;

use App\Models\User;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Actions\RenderDocument;
use App\Modules\Platform\Actions\RespondWithPdf;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Reporting\Data\ReportPeriod;
use App\Modules\Reporting\Documents\ReportDocument;
use App\Modules\Reporting\Enums\ReportFormat;
use App\Modules\Reporting\Enums\ReportType;
use App\Modules\Reporting\Queries\ReportCsv;
use App\Modules\Reporting\Queries\Reports;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers with a report as a file (#63) and audits it as
 * `reporting.report.exported`, as every export is (DES-0003 "Audit log"). The
 * file has the figures its reader sees on the page. The caller checks that
 * they may export reports.
 */
class ExportReport
{
    public const string AUDIT_EVENT = 'reporting.report.exported';

    public function __construct(
        private readonly Reports $reports,
        private readonly ReportCsv $csv,
        private readonly ReportDocument $document,
        private readonly RenderDocument $renderDocument,
        private readonly RespondWithPdf $respondWithPdf,
        private readonly RecordAudit $recordAudit,
    ) {}

    public function handle(User $user, ReportType $type, ReportPeriod $period, ReportFormat $format): Response
    {
        $report = $this->reports->make($type, $user, $period);
        $fileName = "{$type->value}-report-{$period->firstDay}-to-{$period->lastDay}.{$format->value}";

        $response = match ($format) {
            ReportFormat::Csv => response($this->csv->contents($report), headers: [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename={$fileName}",
                'Cache-Control' => 'private, no-store',
            ]),
            ReportFormat::Pdf => $this->respondWithPdf->made(
                $this->renderDocument->withData(ReportDocument::KEY, $this->document->data($report)),
                $fileName,
            ),
        };

        $this->recordAudit->handle(new AuditEntry(
            event: self::AUDIT_EVENT,
            context: ['report' => $type->value, 'format' => $format->value, 'from' => $period->firstDay, 'to' => $period->lastDay],
            actorId: $user->id,
        ));

        return $response;
    }
}
