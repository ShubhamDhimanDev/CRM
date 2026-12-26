<?php

namespace App\Modules\Activities\Automation;

use App\Modules\Activities\ActivitiesModule;
use App\Modules\Activities\Data\Settings\AgendaSettings;
use App\Modules\Activities\Jobs\SendDailyAgenda;
use App\Modules\Activities\Queries\MyTasks;
use App\Modules\Automation\Contracts\Action;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Automation\Data\ActionContext;
use App\Modules\Automation\Models\AutomationSchedule;
use App\Modules\Platform\Contracts\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The rule step "send everybody their tasks for the day" (DES-0008 "Actions",
 * #30): one job for each user with a task that is overdue or due today. An
 * agenda missed on a business day is not sent on a day off.
 */
class SendDailyAgendasStep implements Action
{
    public function __construct(
        private readonly Settings $settings,
        private readonly MyTasks $myTasks,
    ) {}

    public function key(): string
    {
        return 'activities.send_daily_agendas';
    }

    public function label(): string
    {
        return __('Email everybody their tasks for the day');
    }

    public function module(): string
    {
        return ActivitiesModule::key();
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
        $clock = Clock::fromSettings($this->settings);

        return $this->settings->get(AgendaSettings::class)->enabled && $clock->isBusinessDay($clock->now());
    }

    public function handle(Model $subject, array $params, ActionContext $context): void
    {
        $clock = Clock::fromSettings($this->settings);
        $day = $clock->localDate($clock->now());
        $userIds = $this->myTasks->ownersWithWorkToday();

        DB::afterCommit(function () use ($userIds, $day): void {
            foreach ($userIds as $userId) {
                SendDailyAgenda::dispatch($userId, $day);
            }
        });
    }
}
