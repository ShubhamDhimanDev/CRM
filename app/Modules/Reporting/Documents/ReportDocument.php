<?php

namespace App\Modules\Reporting\Documents;

use App\Modules\Platform\Data\DocumentData;
use App\Modules\Reporting\Data\Report;
use App\Modules\Reporting\Data\ReportRow;
use App\Modules\Reporting\Data\ReportTable;
use App\Modules\Reporting\Queries\ReportText;

/**
 * What the PDF of a report prints. It is of no record, so it is no
 * `DocumentBuilder`: `RenderDocument::withData()` takes it.
 */
class ReportDocument
{
    public const string KEY = 'reporting.report';

    public function __construct(private readonly ReportText $text) {}

    public function data(Report $report): DocumentData
    {
        return new DocumentData(
            title: $report->type->label(),
            number: $this->text->period($report->period),
            view: [
                'totals' => [$this->cells($report->total), $this->cells($report->before)],
                'hasAds' => $report->hasAds(),
                'periodBefore' => $this->text->period($report->periodBefore),
                'tables' => array_map(fn (ReportTable $table): array => [
                    'title' => $table->by->label(),
                    'nameLabel' => $table->by->nameLabel(),
                    'hasAds' => $table->hasAds(),
                    'rows' => array_map($this->cells(...), $table->rows),
                ], $report->tables),
            ],
        );
    }

    /**
     * @return array{name: string, leads: string, response: string, won: string, lost: string, winRate: string, value: string, spend: string, costPerLead: string, returnOnSpend: string}
     */
    private function cells(ReportRow $row): array
    {
        return [
            'name' => $row->name,
            'leads' => $this->text->count($row->leads),
            'response' => $this->text->duration($row->responseSeconds()),
            'won' => $this->text->count($row->won),
            'lost' => $this->text->count($row->lost),
            'winRate' => $this->text->percent($row->winRate()),
            'value' => $this->text->money($row->value),
            'spend' => $this->text->money($row->ads?->spend),
            'costPerLead' => $this->text->money($row->ads?->costPerLead()),
            'returnOnSpend' => $this->text->times($row->ads?->returnOnSpend()),
        ];
    }
}
