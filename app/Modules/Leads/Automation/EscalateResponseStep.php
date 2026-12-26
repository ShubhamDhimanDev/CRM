<?php

namespace App\Modules\Leads\Automation;

use App\Modules\Automation\Contracts\Action;
use App\Modules\Automation\Data\ActionContext;
use App\Modules\Leads\Actions\EscalateLead;
use App\Modules\Leads\LeadsModule;
use App\Modules\Pipelines\Models\Deal;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule step "nobody contacted the lead in time" (DES-0008 "Actions",
 * #26). It is skipped once somebody contacted the customer.
 */
class EscalateResponseStep implements Action
{
    public function __construct(private readonly EscalateLead $escalateLead) {}

    public function key(): string
    {
        return 'leads.escalate_response';
    }

    public function label(): string
    {
        return __('Tell the managers that nobody contacted the lead');
    }

    public function module(): string
    {
        return LeadsModule::key();
    }

    public function subjectTypes(): array
    {
        return [Deal::ALIAS];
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
        return $subject instanceof Deal && $this->escalateLead->isDue($subject);
    }

    public function handle(Model $subject, array $params, ActionContext $context): void
    {
        if ($subject instanceof Deal) {
            $this->escalateLead->handle($subject);
        }
    }
}
