<?php

namespace App\Modules\Pipelines\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Pipelines\Data\Settings\PipelineLabelsSettings;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use App\Modules\Pipelines\Queries\ActivePipelines;
use App\Modules\Pipelines\Queries\BoardColumns;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Contracts\RecordVisibility;
use App\Modules\Platform\Contracts\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Kanban board of an active pipeline (DES-0007 "Board", #21; page in
 * TASK-0072): the deals the user sees, by stage.
 */
class BoardController extends Controller
{
    public function __construct(
        private readonly BoardColumns $board,
        private readonly ActivePipelines $pipelines,
        private readonly RecordVisibility $visibility,
    ) {}

    /**
     * The menu's address: opens the default pipeline's board, or the first
     * active one's.
     */
    public function index(Request $request): RedirectResponse|Response
    {
        $user = $this->viewer($request);
        $pipeline = Pipeline::query()
            ->whereNull('archived_at')
            ->orderByDesc('is_default')
            ->orderBy('position')
            ->orderBy('id')
            ->first();

        if ($pipeline === null) {
            return Inertia::render('pipelines/board/empty', ['canManage' => $user->can('pipelines.pipeline.update')]);
        }

        return to_route('pipelines.board.show', $pipeline);
    }

    public function show(Request $request, Pipeline $pipeline, Settings $settings, CustomFields $customFields): Response
    {
        $user = $this->viewer($request);
        abort_if($pipeline->isArchived(), 404);

        return Inertia::render('pipelines/board/show', [
            'pipeline' => ['id' => $pipeline->id, 'name' => $pipeline->name],
            'pipelines' => $this->pipelines->options(),
            'columns' => fn (): array => $this->board->columns($user, $pipeline),
            'closedDaysShown' => $this->board->closedDaysShown(),
            'customFieldLayout' => fn (): array => $customFields->layoutFor(Deal::ALIAS),
            'labels' => $settings->get(PipelineLabelsSettings::class)->toArray(),
            'can' => ['create' => $user->can('pipelines.deal.create')],
        ]);
    }

    /**
     * One column's next cards, for loading more as the user scrolls.
     */
    public function column(Request $request, Pipeline $pipeline, PipelineStage $stage): JsonResponse
    {
        $user = $this->viewer($request);
        abort_if($pipeline->isArchived() || $stage->pipeline_id !== $pipeline->id || $stage->isArchived(), 404);

        $cursor = $request->query('cursor');

        return response()->json($this->board->more($user, $stage, is_string($cursor) ? $cursor : null));
    }

    private function viewer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->visibility->permits($user, Deal::VIEW_PERMISSION), 403);

        return $user;
    }
}
