<?php

namespace App\Modules\Reporting\Automation;

use App\Modules\Automation\Contracts\Action;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Automation\Data\ActionContext;
use App\Modules\Automation\Models\AutomationSchedule;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Reporting\Data\ReportPeriod;
use App\Modules\Reporting\Data\Settings\ReportSummarySettings;
use App\Modules\Reporting\Enums\SummaryFrequency;
use App\Modules\Reporting\Jobs\SendReportSummary;
use App\Modules\Reporting\Queries\SummaryRecipients;
use App\Modules\Reporting\ReportingModule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The rule step "email the report" (DES-0024, #63): one job for each person
 * who gets it.
 */
class SendReportSummariesStep implements Action
{
    public function __construct(
        private readonly Settings $settings,
        private readonly SummaryRecipients $recipients,
    ) {}

    public function key(): string
    {
        return 'reporting.send_summaries';
    }

    public function label(): string
    {
        return __('Email the report to the people chosen under Report email');
    }

    public function module(): string
    {
        return ReportingModule::key();
    }

    public function subjectTypes(): array
    {
        return [(new AutomationSchedule)->getMorphClass()];
    }

    public function paramRules(): array
    {
        return [];
    }

    public function paramFields(array $params): array
    {
        return [];
    }

    public function guard(Model $subject, array $params, array $context): bool
    {
        return $this->settings->get(ReportSummarySettings::class)->enabled;
    }

    public function handle(Model $subject, array $params, ActionContext $context): void
    {
        $settings = $this->settings->get(ReportSummarySettings::class);
        $period = $this->period($settings, $context->occurredAt);
        $userIds = $this->recipients->chosen($settings)->modelKeys();

        DB::afterCommit(function () use ($userIds, $period): void {
            foreach ($userIds as $userId) {
                SendReportSummary::dispatch($userId, $period->firstDay, $period->lastDay);
            }
        });
    }

    /**
     * The week or month that ended before the day the email was due, also
     * when it goes out a day late after an outage.
     */
    private function period(ReportSummarySettings $settings, CarbonImmutable $occurredAt): ReportPeriod
    {
        $clock = Clock::fromSettings($this->settings);
        $day = $clock->localDate($occurredAt);

        if ($settings->frequency === SummaryFrequency::Weekly) {
            $due = $clock->addDays($day, -(($clock->weekdayOf($day) - $settings->weekday + 7) % 7));

            return ReportPeriod::days($clock, $clock->addDays($due, -7), $clock->addDays($due, -1));
        }

        $month = CarbonImmutable::parse($day, 'UTC')->startOfMonth()->subMonth();

        return ReportPeriod::days($clock, $month->toDateString(), $month->endOfMonth()->toDateString());
    }
}
