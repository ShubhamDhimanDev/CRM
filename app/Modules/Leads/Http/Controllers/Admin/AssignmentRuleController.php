<?php

namespace App\Modules\Leads\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Leads\Actions\ReorderAssignmentRules;
use App\Modules\Leads\Actions\SaveAssignmentDefaults;
use App\Modules\Leads\Actions\SaveAssignmentRule;
use App\Modules\Leads\Actions\SetAssignmentRuleActive;
use App\Modules\Leads\Actions\SetAssignmentRuleArchived;
use App\Modules\Leads\Data\AssignmentConditions;
use App\Modules\Leads\Data\Settings\LeadAssignmentSettings;
use App\Modules\Leads\Http\Requests\AssignmentRuleRequest;
use App\Modules\Leads\Http\Requests\ReorderRequest;
use App\Modules\Leads\Models\AssignmentRule;
use App\Modules\Leads\Queries\AssignmentChoices;
use App\Modules\Platform\Contracts\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The assignment rules admin page, with who gets a lead no rule matches
 * (DES-0007 "Assignment", #17, TASK-0079). Routes require
 * `leads.assignment_rule.update`.
 */
class AssignmentRuleController extends Controller
{
    public function index(Settings $settings, AssignmentChoices $choices): Response
    {
        $defaults = $settings->get(LeadAssignmentSettings::class);

        return Inertia::render('leads/admin/assignment-rules', [
            'rules' => AssignmentRule::query()->with('users:id')->orderBy('position')->orderBy('id')->get()->map(fn (AssignmentRule $rule): array => [
                'id' => $rule->id,
                'name' => $rule->name,
                'strategy' => $rule->strategy->value,
                'users' => $rule->users->map(fn (User $user): string => (string) $user->id)->values()->all(),
                'teamId' => $rule->team_id === null ? null : (string) $rule->team_id,
                'conditions' => $this->conditions($rule),
                'isActive' => $rule->is_active,
                'isArchived' => $rule->archived_at !== null,
            ])->values()->all(),
            'defaults' => [
                'ownerId' => $defaults->default_owner_id === null ? null : (string) $defaults->default_owner_id,
                'teamId' => $defaults->default_team_id === null ? null : (string) $defaults->default_team_id,
            ],
            'choices' => $choices->handle(),
        ]);
    }

    public function store(AssignmentRuleRequest $request, SaveAssignmentRule $saveAssignmentRule): RedirectResponse
    {
        $rule = $saveAssignmentRule->handle($this->actor($request), null, $request->ruleData());

        return $this->saved(__(':rule added.', ['rule' => $rule->name]));
    }

    public function update(AssignmentRuleRequest $request, AssignmentRule $rule, SaveAssignmentRule $saveAssignmentRule): RedirectResponse
    {
        $rule = $saveAssignmentRule->handle($this->actor($request), $rule, $request->ruleData());

        return $this->saved(__(':rule saved.', ['rule' => $rule->name]));
    }

    public function reorder(ReorderRequest $request, ReorderAssignmentRules $reorderAssignmentRules): RedirectResponse
    {
        $reorderAssignmentRules->handle($this->actor($request), $request->ids());

        return $this->saved(__('Order of the rules saved.'));
    }

    public function setActive(Request $request, AssignmentRule $rule, SetAssignmentRuleActive $setAssignmentRuleActive): RedirectResponse
    {
        $request->validate(['active' => ['required', 'boolean']]);
        $rule = $setAssignmentRuleActive->handle($this->actor($request), $rule, $request->boolean('active'));

        return $this->saved($rule->is_active ? __(':rule is on.', ['rule' => $rule->name]) : __(':rule is off.', ['rule' => $rule->name]));
    }

    public function archive(Request $request, AssignmentRule $rule, SetAssignmentRuleArchived $setAssignmentRuleArchived): RedirectResponse
    {
        $setAssignmentRuleArchived->handle($this->actor($request), $rule, true);

        return $this->saved(__(':rule archived.', ['rule' => $rule->name]));
    }

    public function unarchive(Request $request, AssignmentRule $rule, SetAssignmentRuleArchived $setAssignmentRuleArchived): RedirectResponse
    {
        $setAssignmentRuleArchived->handle($this->actor($request), $rule, false);

        return $this->saved(__(':rule restored. It is last and switched off.', ['rule' => $rule->name]));
    }

    public function updateDefaults(Request $request, SaveAssignmentDefaults $saveAssignmentDefaults): RedirectResponse
    {
        $request->validate([
            'default_owner_id' => ['nullable', 'integer'],
            'default_team_id' => ['nullable', 'integer'],
        ]);

        $saveAssignmentDefaults->handle(
            $this->actor($request),
            $request->filled('default_owner_id') ? $request->integer('default_owner_id') : null,
            $request->filled('default_team_id') ? $request->integer('default_team_id') : null,
        );

        return $this->saved(__('Default saved.'));
    }

    /**
     * Every condition as a list of option values, an unset one empty.
     *
     * @return array{pipelines: list<string>, sources: list<string>, service_areas: list<string>, channels: list<string>}
     */
    private function conditions(AssignmentRule $rule): array
    {
        $conditions = AssignmentConditions::fromArray($rule->conditions);

        return [
            'pipelines' => array_map(strval(...), $conditions->pipelines),
            'sources' => array_map(strval(...), $conditions->sources),
            'service_areas' => array_map(strval(...), $conditions->serviceAreas),
            'channels' => $conditions->channels,
        ];
    }

    private function saved(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('leads.assignment-rules.index');
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
