<?php

namespace App\Modules\Pipelines\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Pipelines\Actions\ChangeDealOwner;
use App\Modules\Pipelines\Actions\DeleteDeal;
use App\Modules\Pipelines\Actions\SetDealAssets;
use App\Modules\Pipelines\Actions\UpdateDeal;
use App\Modules\Pipelines\Contracts\DealPanelRegistry;
use App\Modules\Pipelines\Data\Settings\PipelineLabelsSettings;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Enums\StageType;
use App\Modules\Pipelines\Http\Requests\DealAssetsRequest;
use App\Modules\Pipelines\Http\Requests\DealOwnerRequest;
use App\Modules\Pipelines\Http\Requests\DealRequest;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\DealStageChange;
use App\Modules\Pipelines\Models\PipelineStage;
use App\Modules\Pipelines\Queries\ActivePipelines;
use App\Modules\Pipelines\Queries\DealList;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Contracts\ImporterRegistry;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Models\Team;
use App\Modules\Platform\Queries\ListExport;
use App\Modules\Platform\Queries\ListQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The deals list, the deal page and the deal form's writes (DES-0007; pages
 * in TASK-0070 and TASK-0071). New deals come through lead capture with the
 * `manual` source (TASK-0054). The list runs through `ListQuery`, so an
 * `own` user only sees their own deals; the record routes use
 * `DealPolicy`. The UI noun comes from `pipelines.labels` (K3).
 */
class DealController extends Controller
{
    public function index(Request $request, ListQuery $listQuery, CustomFields $customFields, Settings $settings, ActivePipelines $pipelines, ListExport $listExport, ImporterRegistry $importers): Response
    {
        $user = $this->actor($request);

        return Inertia::render('pipelines/deals/index', [
            ...$listQuery->page($request, DealList::KEY),
            'customFieldLayout' => $customFields->layoutFor(Deal::ALIAS),
            'pipelines' => $pipelines->options(),
            'labels' => $settings->get(PipelineLabelsSettings::class)->toArray(),
            'can' => [
                'create' => $user->can('pipelines.deal.create'),
                'export' => $listExport->isAllowed($user, DealList::KEY),
            ],
            'importer' => $importers->getForRecords($user, Deal::ALIAS)?->key(),
        ]);
    }

    public function show(Request $request, Deal $deal, CustomFields $customFields, Settings $settings, DealPanelRegistry $panels): Response
    {
        $user = $this->actor($request);
        Gate::authorize('view', $deal);

        $deal->load(['contact:id,display_name,email,phone,deleted_at', 'pipeline:id,name', 'stage:id,name,type', 'owner:id,name', 'team:id,name', 'lostReason:id,label', 'tags']);
        $canReopen = $deal->status === DealStatus::Lost && $user->can('reopen', $deal);
        $history = DealStageChange::query()
            ->where('deal_id', $deal->id)
            ->with(['fromStage:id,name', 'toStage:id,name', 'changedBy:id,name'])
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return Inertia::render('pipelines/deals/show', [
            'deal' => [
                'id' => $deal->id,
                'title' => $deal->title,
                'status' => $deal->status->value,
                'value' => $deal->value?->storageValue(),
                'priority' => $deal->priority->value,
                'contact' => [
                    'id' => $deal->contact->id,
                    'displayName' => $deal->contact->display_name,
                    'email' => $deal->contact->email,
                    'phone' => $deal->contact->phone,
                    'canView' => $user->can('view', $deal->contact),
                ],
                'pipeline' => ['id' => $deal->pipeline->id, 'name' => $deal->pipeline->name],
                'stage' => ['id' => $deal->stage->id, 'name' => $deal->stage->name, 'type' => $deal->stage->type->value],
                'owner' => $deal->owner === null ? null : ['id' => $deal->owner->id, 'name' => $deal->owner->name],
                'team' => $deal->team === null ? null : ['id' => $deal->team->id, 'name' => $deal->team->name],
                'stageEnteredAt' => $deal->stage_entered_at->toIso8601String(),
                'firstContactedAt' => $deal->first_contacted_at?->toIso8601String(),
                'lastActivityAt' => $deal->last_activity_at?->toIso8601String(),
                'wonAt' => $deal->won_at?->toIso8601String(),
                'lostAt' => $deal->lost_at?->toIso8601String(),
                'lostReason' => $deal->lostReason?->label,
                'lostNote' => $deal->lost_note,
                'createdAt' => $deal->created_at?->toIso8601String(),
                'customFields' => $deal->customFields(),
                'tags' => $deal->tags->map(fn ($tag): array => ['id' => $tag->id, 'name' => $tag->name, 'colour' => $tag->colour])->values()->all(),
            ],
            'stageHistory' => $history->map(fn (DealStageChange $change): array => [
                'id' => $change->id,
                'from' => $change->fromStage?->name,
                'to' => $change->toStage->name,
                'by' => $change->changedBy?->name,
                'at' => $change->changed_at->toIso8601String(),
            ])->values()->all(),
            'panels' => $panels->forDeal($deal, $user),
            'assignment' => Inertia::optional(fn (): ?array => $user->can('assign', $deal) ? $this->assignmentOptions() : null),
            'openStages' => $canReopen ? $this->openStages($deal->pipeline_id) : [],
            'customFieldLayout' => $customFields->layoutFor(Deal::ALIAS, $deal),
            'labels' => $settings->get(PipelineLabelsSettings::class)->toArray(),
            'can' => [
                'update' => $user->can('update', $deal),
                'assign' => $user->can('assign', $deal),
                'close' => $deal->status === DealStatus::Open && $user->can('update', $deal),
                'reopen' => $canReopen,
                'delete' => $user->can('delete', $deal),
            ],
        ]);
    }

    public function update(DealRequest $request, Deal $deal, UpdateDeal $updateDeal): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('update', $deal);

        $deal = DB::transaction(function () use ($request, $user, $deal, $updateDeal): Deal {
            $deal = $updateDeal->handle($user, $deal, $request->string('title')->toString(), $request->value(), $request->priority());

            if (($values = $request->customFieldValues()) !== null) {
                $deal->saveCustomFields($values, $user);
            }

            if (($tags = $request->tagNames()) !== null) {
                $deal->syncTags($tags, $user);
            }

            return $deal;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':deal saved.', ['deal' => $deal->title])]);

        return to_route('deals.show', $deal);
    }

    /**
     * Which assets of the customer's company the deal is about (DES-0026).
     */
    public function updateAssets(DealAssetsRequest $request, Deal $deal, SetDealAssets $setDealAssets): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('update', $deal);

        $setDealAssets->handle($user, $deal, $request->assetIds());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':deal saved.', ['deal' => $deal->title])]);

        return to_route('deals.show', $deal);
    }

    public function changeOwner(DealOwnerRequest $request, Deal $deal, ChangeDealOwner $changeDealOwner): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('assign', $deal);

        $owner = $request->filled('owner_id') ? User::query()->findOrFail($request->integer('owner_id')) : null;
        $team = $request->filled('team_id') ? Team::query()->findOrFail($request->integer('team_id')) : null;
        $deal = $changeDealOwner->handle($user, $deal, $owner, $team);

        Inertia::flash('toast', ['type' => 'success', 'message' => $owner === null
            ? __(':deal is now unassigned.', ['deal' => $deal->title])
            : __(':deal now belongs to :owner.', ['deal' => $deal->title, 'owner' => $owner->name])]);

        // With the owner the user's own access may have gone.
        return $user->can('view', $deal) ? to_route('deals.show', $deal) : to_route('deals.index');
    }

    public function destroy(Request $request, Deal $deal, DeleteDeal $deleteDeal): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('delete', $deal);

        $deleteDeal->handle($user, $deal);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':deal deleted.', ['deal' => $deal->title])]);

        return to_route('deals.index');
    }

    /**
     * The stages a lost deal can be reopened in, in board order.
     *
     * @return list<array{id: int, name: string}>
     */
    private function openStages(int $pipelineId): array
    {
        $stages = [];

        foreach (PipelineStage::query()
            ->where('pipeline_id', $pipelineId)
            ->where('type', StageType::Open)
            ->whereNull('archived_at')
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'name']) as $stage) {
            $stages[] = ['id' => $stage->id, 'name' => $stage->name];
        }

        return $stages;
    }

    /**
     * Who and which team a deal may be given to: active ones, by name.
     *
     * @return array{owners: list<array{id: int, name: string}>, teams: list<array{id: int, name: string}>}
     */
    private function assignmentOptions(): array
    {
        $options = ['owners' => [], 'teams' => []];

        foreach (User::query()->whereNull('deactivated_at')->orderBy('name')->orderBy('id')->get(['id', 'name']) as $owner) {
            $options['owners'][] = ['id' => $owner->id, 'name' => $owner->name];
        }

        foreach (Team::query()->whereNull('archived_at')->orderBy('name')->orderBy('id')->get(['id', 'name']) as $team) {
            $options['teams'][] = ['id' => $team->id, 'name' => $team->name];
        }

        return $options;
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
