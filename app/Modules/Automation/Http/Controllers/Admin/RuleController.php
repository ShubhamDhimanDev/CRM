<?php

namespace App\Modules\Automation\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Automation\Actions\ChangeAutomationRule;
use App\Modules\Automation\Actions\SetAutomationRuleActive;
use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Automation\Http\Requests\ChangeRuleRequest;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Queries\AutomationLog;
use App\Modules\Automation\Queries\AutomationRules;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The automation rules admin page (DES-0008 "Admin and permissions",
 * TASK-0112). The routes require `automation.rule.update`.
 */
class RuleController extends Controller
{
    public function __construct(private readonly AutomationRegistry $registry) {}

    public function index(Request $request, AutomationRules $rules, Settings $settings): Response
    {
        return Inertia::render('automation/admin/rules', [
            'rules' => $rules->handle(),
            'timezone' => $settings->get(RegionalSettings::class)->timezone,
            'canViewLog' => $this->actor($request)->can(AutomationLog::VIEW_PERMISSION),
        ]);
    }

    public function update(ChangeRuleRequest $request, AutomationRule $rule, ChangeAutomationRule $changeAutomationRule): RedirectResponse
    {
        abort_if($this->registry->isManaged($rule), 404);
        $rule = $changeAutomationRule->handle($this->actor($request), $rule, $request->steps());

        return $this->saved(__(':rule saved.', ['rule' => $rule->name]));
    }

    public function setActive(Request $request, AutomationRule $rule, SetAutomationRuleActive $setAutomationRuleActive): RedirectResponse
    {
        abort_if($this->registry->isManaged($rule), 404);
        $request->validate(['active' => ['required', 'boolean']]);
        $rule = $setAutomationRuleActive->handle($this->actor($request), $rule, $request->boolean('active'));

        return $this->saved($rule->is_active ? __(':rule is on.', ['rule' => $rule->name]) : __(':rule is off.', ['rule' => $rule->name]));
    }

    private function saved(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('automation.rules.index');
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
