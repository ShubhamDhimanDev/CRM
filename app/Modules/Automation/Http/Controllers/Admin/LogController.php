<?php

namespace App\Modules\Automation\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Queries\AutomationLog;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The automation log (DES-0008 "Admin and permissions", TASK-0112): what the
 * rules did, or with `?show=waiting` what waits. The route requires
 * `automation.run.view`.
 */
class LogController extends Controller
{
    public function index(Request $request, AutomationLog $log, Settings $settings): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $regional = $settings->get(RegionalSettings::class);
        $ruleId = $request->integer('rule') ?: null;
        $showsWaiting = $request->query('show') === 'waiting';
        $chosen = $request->query('result');
        $result = ! $showsWaiting && is_string($chosen) && array_key_exists($chosen, AutomationLog::RESULTS) ? $chosen : null;

        return Inertia::render('automation/admin/log', [
            'rows' => $showsWaiting ? $log->waiting($user, $ruleId) : $log->runs($user, $ruleId, $result),
            'filters' => [
                'show' => $showsWaiting ? 'waiting' : 'runs',
                'rule' => $ruleId,
                'result' => $result,
            ],
            'rules' => AutomationRule::query()->orderBy('name')->orderBy('id')->get(['id', 'name'])
                ->map(fn (AutomationRule $rule): array => ['value' => (string) $rule->id, 'label' => $rule->name])
                ->all(),
            'timezone' => $regional->timezone,
            'locale' => $regional->locale,
        ]);
    }
}
