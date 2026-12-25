<?php

namespace App\Modules\Leads\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Leads\Actions\CreateChannelRule;
use App\Modules\Leads\Actions\ReorderChannelRules;
use App\Modules\Leads\Actions\UpdateChannelRule;
use App\Modules\Leads\Data\ChannelConditions;
use App\Modules\Leads\Data\FieldTargets;
use App\Modules\Leads\Data\Settings\LeadChannelsSettings;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\Http\Requests\ChannelRuleRequest;
use App\Modules\Leads\Http\Requests\ReorderRequest;
use App\Modules\Leads\Models\ChannelRule;
use App\Modules\Platform\Contracts\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The channel rules admin page (DES-0007 K10, TASK-0077). Routes require
 * `leads.channel_rule.update`.
 */
class ChannelRuleController extends Controller
{
    public function index(Settings $settings): Response
    {
        $channels = $settings->get(LeadChannelsSettings::class);

        return Inertia::render('leads/admin/channel-rules', [
            'rules' => ChannelRule::query()->orderBy('position')->orderBy('id')->get()->map(fn (ChannelRule $rule): array => [
                'id' => $rule->id,
                'name' => $rule->name,
                'conditions' => (object) ChannelConditions::fromArray($rule->conditions)->toArray(),
                'channel' => $rule->channel,
                'channelLabel' => $channels->label($rule->channel),
                'isActive' => $rule->is_active,
            ])->values()->all(),
            'channels' => array_map(fn (array $channel): array => ['value' => $channel['key'], 'label' => $channel['label']], $channels->channels),
            'sourceTypes' => array_map(fn (SourceType $type): array => ['value' => $type->value, 'label' => __($type->label())], SourceType::cases()),
            'clickIds' => FieldTargets::CLICK_IDS,
        ]);
    }

    public function store(ChannelRuleRequest $request, CreateChannelRule $createChannelRule): RedirectResponse
    {
        $rule = $createChannelRule->handle(
            $this->actor($request),
            $request->string('name')->toString(),
            $request->conditions(),
            $request->string('channel')->toString(),
            $request->boolean('is_active'),
        );

        return $this->saved(__(':rule added.', ['rule' => $rule->name]));
    }

    public function update(ChannelRuleRequest $request, ChannelRule $rule, UpdateChannelRule $updateChannelRule): RedirectResponse
    {
        $rule = $updateChannelRule->handle(
            $this->actor($request),
            $rule,
            $request->string('name')->toString(),
            $request->conditions(),
            $request->string('channel')->toString(),
            $request->boolean('is_active'),
        );

        return $this->saved(__(':rule saved.', ['rule' => $rule->name]));
    }

    public function reorder(ReorderRequest $request, ReorderChannelRules $reorderChannelRules): RedirectResponse
    {
        $reorderChannelRules->handle($this->actor($request), $request->ids());

        return $this->saved(__('Order of the rules saved.'));
    }

    private function saved(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('leads.channel-rules.index');
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
