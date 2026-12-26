<?php

namespace App\Modules\Scheduling\Automation;

use App\Modules\Automation\Contracts\Action;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Automation\Data\ActionContext;
use App\Modules\Automation\Models\AutomationSchedule;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Scheduling\Data\Settings\TechnicianDigestSettings;
use App\Modules\Scheduling\Jobs\SendNextDayJobs;
use App\Modules\Scheduling\Queries\JobsOfTechnician;
use App\Modules\Scheduling\SchedulingModule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The rule step "send technicians their jobs of the next day" (DES-0010
 * "Conditions / actions"): one queued job for each technician who has any. A
 * late list still goes out until its day is over.
 */
class SendNextDayJobsStep implements Action
{
    public function __construct(
        private readonly Settings $settings,
        private readonly JobsOfTechnician $jobsOfTechnician,
    ) {}

    public function key(): string
    {
        return 'scheduling.send_next_day_jobs';
    }

    public function label(): string
    {
        return __('Send technicians their jobs of the next day');
    }

    public function module(): string
    {
        return SchedulingModule::key();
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
        return $this->settings->get(TechnicianDigestSettings::class)->enabled;
    }

    public function handle(Model $subject, array $params, ActionContext $context): void
    {
        $clock = Clock::fromSettings($this->settings);
        $day = $clock->addDays($context->occurredAt, 1);
        $technicianIds = $day < $clock->localDate($clock->now()) ? [] : $this->jobsOfTechnician->busyOn($day);

        DB::afterCommit(function () use ($technicianIds, $day): void {
            foreach ($technicianIds as $technicianId) {
                SendNextDayJobs::dispatch($technicianId, $day);
            }
        });
    }
}
