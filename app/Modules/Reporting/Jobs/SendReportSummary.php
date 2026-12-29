<?php

namespace App\Modules\Reporting\Jobs;

use App\Models\User;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Reporting\Data\Report;
use App\Modules\Reporting\Data\ReportPeriod;
use App\Modules\Reporting\Data\ReportRow;
use App\Modules\Reporting\Enums\PeriodChoice;
use App\Modules\Reporting\Enums\ReportType;
use App\Modules\Reporting\Queries\Reports;
use App\Modules\Reporting\Queries\ReportText;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;

/**
 * Emails one user the figures of a week or month (DES-0024, #63), worked out
 * from the deals they may see: notification type `reporting.summary`. The
 * same period is not sent twice within a day.
 */
class SendReportSummary implements ShouldQueue
{
    use Queueable;

    /**
     * The notification type Reporting registers.
     */
    public const string TYPE = 'reporting.summary';

    /**
     * Sources named, so the text fits a notification.
     */
    private const int SOURCES_NAMED = 5;

    private const int NAME_MAX = 40;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [30, 300];

    /**
     * @param  string  $firstDay  `Y-m-d`
     * @param  string  $lastDay  `Y-m-d`, included
     */
    public function __construct(public int $userId, public string $firstDay, public string $lastDay)
    {
        $this->onQueue(QueueName::Reports->value);
    }

    public function handle(Reports $reports, ReportText $text, Clock $clock, NotifyUsers $notifyUsers): void
    {
        $user = User::query()->find($this->userId);

        // Their access may have changed since the job was queued.
        if ($user === null || ! $reports->isAllowed($user)) {
            return;
        }

        $report = $reports->make(ReportType::Sources, $user, ReportPeriod::days($clock, $this->firstDay, $this->lastDay));

        $notifyUsers->handle(
            self::TYPE,
            [$user],
            new NotificationData(
                title: __('Your report: :period', ['period' => $text->period($report->period)]),
                body: implode("\n\n", array_filter([$this->figures($report, $text), $this->sources($report, $text)])),
                url: route('reporting.reports.show', [
                    'report' => ReportType::Sources->value,
                    'period' => PeriodChoice::Custom->value,
                    'from' => $this->firstDay,
                    'to' => $this->lastDay,
                ], absolute: false),
                actionLabel: __('Open the report'),
            ),
            "user:{$user->id}:{$this->firstDay}:{$this->lastDay}",
        );
    }

    private function figures(Report $report, ReportText $text): string
    {
        $line = fn (string $label, string $now, string $before): string => __(':label: :now (the period before: :before)', ['label' => $label, 'now' => $now, 'before' => $before]);
        $total = $report->total;
        $before = $report->before;

        return implode("\n", [
            $line(__('New leads'), $text->count($total->leads), $text->count($before->leads)),
            $line(__('Time to first contact'), $text->duration($total->responseSeconds()), $text->duration($before->responseSeconds())),
            $line(__('Won'), $text->count($total->won), $text->count($before->won)),
            $line(__('Won value'), $text->money($total->value), $text->money($before->value)),
            $line(__('Lost'), $text->count($total->lost), $text->count($before->lost)),
            $line(__('Win rate'), $text->percent($total->winRate()), $text->percent($before->winRate())),
            ...($report->hasAds() ? [
                $line(__('Ad spend'), $text->money($total->ads?->spend), $text->money($before->ads?->spend)),
                $line(__('Cost per lead'), $text->money($total->ads?->costPerLead()), $text->money($before->ads?->costPerLead())),
                $line(__('Return on ad spend'), $text->times($total->ads?->returnOnSpend()), $text->times($before->ads?->returnOnSpend())),
            ] : []),
        ]);
    }

    private function sources(Report $report, ReportText $text): ?string
    {
        $rows = $report->tables[0]->rows ?? [];

        if ($rows === []) {
            return null;
        }

        $lines = array_map(fn (ReportRow $row): string => '- '.__(':name: :leads leads, :won won, :value', [
            'name' => Str::limit($row->name, self::NAME_MAX),
            'leads' => $text->count($row->leads),
            'won' => $text->count($row->won),
            'value' => $text->money($row->value),
        ]), array_slice($rows, 0, self::SOURCES_NAMED));

        if (count($rows) > self::SOURCES_NAMED) {
            $lines[] = __('and :count more', ['count' => count($rows) - self::SOURCES_NAMED]);
        }

        return implode("\n", [__('By source'), ...$lines]);
    }
}
