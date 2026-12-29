<?php

namespace App\Modules\Scheduling\Automation;

use App\Modules\Automation\Contracts\Action;
use App\Modules\Automation\Data\ActionContext;
use App\Modules\Automation\Models\AutomationSchedule;
use App\Modules\Scheduling\Jobs\PlanServiceCall;
use App\Modules\Scheduling\Queries\ServiceDays;
use App\Modules\Scheduling\SchedulingModule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The rule step "have customers called who did not book" (DES-0028): one
 * queued job for each customer.
 */
class PlanServiceCallsStep implements Action
{
    public function __construct(private readonly ServiceDays $serviceDays) {}

    public function key(): string
    {
        return 'scheduling.plan_service_calls';
    }

    public function label(): string
    {
        return __('Create a task to call customers who did not book');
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
        return true;
    }

    public function handle(Model $subject, array $params, ActionContext $context): void
    {
        $contactIds = $this->serviceDays->contactsToCall();

        DB::afterCommit(function () use ($contactIds): void {
            foreach ($contactIds as $contactId) {
                PlanServiceCall::dispatch($contactId);
            }
        });
    }
}
