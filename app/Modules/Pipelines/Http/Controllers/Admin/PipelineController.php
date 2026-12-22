<?php

namespace App\Modules\Pipelines\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Pipelines\Actions\ArchivePipeline;
use App\Modules\Pipelines\Actions\CreatePipeline;
use App\Modules\Pipelines\Actions\RenamePipeline;
use App\Modules\Pipelines\Actions\ReorderPipelines;
use App\Modules\Pipelines\Actions\SetDefaultPipeline;
use App\Modules\Pipelines\Actions\StageRules;
use App\Modules\Pipelines\Actions\UnarchivePipeline;
use App\Modules\Pipelines\Contracts\StagePurposeRegistry;
use App\Modules\Pipelines\Data\StagePurpose;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Http\Requests\PipelineNameRequest;
use App\Modules\Pipelines\Http\Requests\ReorderRequest;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use App\Modules\Platform\Contracts\CustomFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The pipelines admin page and its pipeline writes (DES-0007, TASK-0050;
 * the page comes in TASK-0069). Routes require `pipelines.pipeline.update`.
 */
class PipelineController extends Controller
{
    public function index(StagePurposeRegistry $purposes, CustomFields $customFields): Response
    {
        $openDeals = Deal::query()
            ->where('status', DealStatus::Open)
            ->groupBy('pipeline_id')
            ->pluck(DB::raw('count(*)'), 'pipeline_id');
        $stageDeals = Deal::query()
            ->groupBy('stage_id')
            ->pluck(DB::raw('count(*)'), 'stage_id');

        $pipelines = Pipeline::query()->with('stages')->orderBy('position')->orderBy('id')->get();

        $requiredFieldOptions = [['value' => StageRules::VALUE_FIELD, 'label' => __('Value')]];

        foreach ($customFields->definitions(Deal::ALIAS) as $field) {
            $requiredFieldOptions[] = ['value' => 'cf.'.$field->key, 'label' => $field->label];
        }

        return Inertia::render('pipelines/admin/pipelines', [
            'pipelines' => $pipelines->map(fn (Pipeline $pipeline): array => [
                'id' => $pipeline->id,
                'key' => $pipeline->key,
                'name' => $pipeline->name,
                'isDefault' => $pipeline->is_default,
                'archived' => $pipeline->isArchived(),
                'openDeals' => (int) ($openDeals[$pipeline->id] ?? 0),
                'stages' => $pipeline->stages->map(fn (PipelineStage $stage): array => [
                    'id' => $stage->id,
                    'key' => $stage->key,
                    'name' => $stage->name,
                    'type' => $stage->type->value,
                    'purpose' => $stage->purpose,
                    'requiredFields' => $stage->required_fields ?? [],
                    'archived' => $stage->archived_at !== null,
                    'deals' => (int) ($stageDeals[$stage->id] ?? 0),
                ])->values()->all(),
            ])->values()->all(),
            'purposes' => array_map(fn (StagePurpose $purpose): array => $purpose->toArray(), $purposes->available()),
            'requiredFieldOptions' => $requiredFieldOptions,
        ]);
    }

    public function store(PipelineNameRequest $request, CreatePipeline $createPipeline): RedirectResponse
    {
        $pipeline = $createPipeline->handle($this->actor($request), $request->string('name')->toString());

        return $this->saved(__(':pipeline created.', ['pipeline' => $pipeline->name]));
    }

    public function update(PipelineNameRequest $request, Pipeline $pipeline, RenamePipeline $renamePipeline): RedirectResponse
    {
        $pipeline = $renamePipeline->handle($this->actor($request), $pipeline, $request->string('name')->toString());

        return $this->saved(__(':pipeline saved.', ['pipeline' => $pipeline->name]));
    }

    public function makeDefault(Request $request, Pipeline $pipeline, SetDefaultPipeline $setDefaultPipeline): RedirectResponse
    {
        $setDefaultPipeline->handle($this->actor($request), $pipeline);

        return $this->saved(__(':pipeline is now the default pipeline.', ['pipeline' => $pipeline->name]));
    }

    public function reorder(ReorderRequest $request, ReorderPipelines $reorderPipelines): RedirectResponse
    {
        $reorderPipelines->handle($this->actor($request), $request->ids());

        return $this->saved(__('Pipeline order saved.'));
    }

    public function archive(Request $request, Pipeline $pipeline, ArchivePipeline $archivePipeline): RedirectResponse
    {
        $archivePipeline->handle($this->actor($request), $pipeline);

        return $this->saved(__(':pipeline archived.', ['pipeline' => $pipeline->name]));
    }

    public function unarchive(Request $request, Pipeline $pipeline, UnarchivePipeline $unarchivePipeline): RedirectResponse
    {
        $unarchivePipeline->handle($this->actor($request), $pipeline);

        return $this->saved(__(':pipeline restored.', ['pipeline' => $pipeline->name]));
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
