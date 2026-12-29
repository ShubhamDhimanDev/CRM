<?php

namespace App\Modules\Reporting\Queries;

use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Csv;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Reporting\Data\Report;
use App\Modules\Reporting\Data\ReportPeriod;
use App\Modules\Reporting\Data\ReportRow;
use RuntimeException;

/**
 * A report as CSV: one table for all of it, so a spreadsheet can filter and
 * sum it. The first column says which part of the report a row belongs to.
 * Numbers have no separators or signs (DES-0007 "Exporters").
 */
class ReportCsv
{
    public function __construct(private readonly Settings $settings) {}

    public function contents(Report $report): string
    {
        $currency = $this->settings->get(RegionalSettings::class)->currency;
        $decimals = $currency === null ? 2 : Currency::of($currency)->minorUnits();
        $sign = $currency === null ? '' : " ({$currency})";
        $stream = fopen('php://temp', 'w+b');

        if ($stream === false || fwrite($stream, Csv::BYTE_ORDER_MARK) === false) {
            throw new RuntimeException('The report file cannot be written.');
        }

        $put = fn (string $part, string $name, ReportRow $row) => Csv::put($stream, [
            $part,
            Csv::escaped($name),
            (string) $row->leads,
            $row->responseSeconds() === null ? '' : (string) round($row->responseSeconds() / 60, 1),
            (string) $row->won,
            (string) $row->lost,
            $row->winRate() === null ? '' : (string) round($row->winRate() * 100, 2),
            $row->value->toDecimalString($decimals),
            ...($report->hasAds() ? [
                $row->ads?->spend->toDecimalString($decimals) ?? '',
                $row->ads?->costPerLead()?->toDecimalString($decimals) ?? '',
                (string) $row->ads?->returnOnSpend(),
            ] : []),
        ]);

        Csv::put($stream, [
            __('Part'), __('Name'), __('Leads'), __('Time to first contact (minutes)'),
            __('Won'), __('Lost'), __('Win rate (%)'), __('Won value').$sign,
            ...($report->hasAds() ? [__('Ad spend').$sign, __('Cost per lead').$sign, __('Return on ad spend (times)')] : []),
        ]);
        $put($report->total->name, $this->days($report->period), $report->total);
        $put($report->before->name, $this->days($report->periodBefore), $report->before);

        foreach ($report->tables as $table) {
            foreach ($table->rows as $row) {
                $put($table->by->label(), $row->name, $row);
            }
        }

        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);

        return $contents === false ? throw new RuntimeException('The report file cannot be read.') : $contents;
    }

    private function days(ReportPeriod $period): string
    {
        return __(':from to :to', ['from' => $period->firstDay, 'to' => $period->lastDay]);
    }
}
