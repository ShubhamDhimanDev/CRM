<?php

namespace App\Modules\Pipelines\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Pipelines\Actions\ArchiveStage;
use App\Modules\Pipelines\Actions\CreateStage;
use App\Modules\Pipelines\Actions\ReorderStages;
use App\Modules\Pipelines\Actions\UnarchiveStage;
use App\Modules\Pipelines\Actions\UpdateStage;
use App\Modules\Pipelines\Data\StageDefinition;
use App\Modules\Pipelines\Enums\StageType;
use App\Modules\Pipelines\Http\Requests\ReorderRequest;
use App\Modules\Pipelines\Http\Requests\StageRequest;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Stage writes of the pipelines admin page (DES-0007, #22, TASK-0050).
 * Routes require `pipelines.pipeline.update`; refusals are validation
 * errors keyed by field, `order` or `stage`.
 */
class StageController extends Controller
{
    public function store(StageRequest $request, Pipeline $pipeline, CreateStage $createStage): RedirectResponse
    {
        $stage = $createStage->handle($this->actor($request), $pipeline, new StageDefinition(
            name: $request->string('name')->toString(),
            type: StageType::tryFrom($request->string('type', 'open')->toString()) ?? StageType::Open,
            purpose: $request->purpose(),
            requiredFields: $request->requiredFields(),
        ));

        return $this->saved(__(':stage added.', ['stage' => $stage->name]));
    }

    public function update(StageRequest $request, PipelineStage $stage, UpdateStage $updateStage): RedirectResponse
    {
        $stage = $updateStage->handle($this->actor($request), $stage, $request->string('name')->toString(), $request->purpose(), $request->requiredFields());

        return $this->saved(__(':stage saved.', ['stage' => $stage->name]));
    }

    public function reorder(ReorderRequest $request, Pipeline $pipeline, ReorderStages $reorderStages): RedirectResponse
    {
        $reorderStages->handle($this->actor($request), $pipeline, $request->ids());

        return $this->saved(__('Stage order saved.'));
    }

    public function archive(Request $request, PipelineStage $stage, ArchiveStage $archiveStage): RedirectResponse
    {
        $archiveStage->handle($this->actor($request), $stage);

        return $this->saved(__(':stage archived.', ['stage' => $stage->name]));
    }

    public function unarchive(Request $request, PipelineStage $stage, UnarchiveStage $unarchiveStage): RedirectResponse
    {
        $unarchiveStage->handle($this->actor($request), $stage);

        return $this->saved(__(':stage restored.', ['stage' => $stage->name]));
    }

    private function saved(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('pipelines.admin.index');
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
