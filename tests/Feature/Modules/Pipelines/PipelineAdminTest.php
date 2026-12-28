<?php

use App\Modules\Pipelines\Enums\StageType;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;

beforeEach(function () {
    $this->pipeline = Pipeline::factory()->default()->withStages()->create();
    $this->stages = PipelineStage::query()->where('pipeline_id', $this->pipeline->id)->get()->keyBy('key');
});

test('only an admin manages pipelines and lost reasons', function (string $role) {
    $this->actingAs(salesOffice()[$role]);

    $this->get(route('pipelines.admin.index'))->assertForbidden();
    $this->post(route('pipelines.admin.store'), ['name' => 'Repairs'])->assertForbidden();
    $this->post(route('pipelines.admin.archive', $this->pipeline))->assertForbidden();
    $this->post(route('pipelines.admin.stages.archive', $this->stages['new']))->assertForbidden();
    $this->get(route('pipelines.lost-reasons.index'))->assertForbidden();
    $this->post(route('pipelines.lost-reasons.store'), ['label' => 'Too dear'])->assertForbidden();
})->with(['manager', 'agent', 'accounts', 'technician']);

test('a stage with deals, a closing stage and the last open stage stay', function () {
    $this->actingAs(adminUser());
    $deal = Deal::factory()->inStage($this->stages['new'])->create();

    $this->post(route('pipelines.admin.stages.archive', $this->stages['new']))->assertSessionHasErrors('stage');
    $this->post(route('pipelines.admin.stages.archive', $this->stages['won']))->assertSessionHasErrors('stage');

    $this->patch(route('deals.stage', $deal), ['stage_id' => $this->stages['contacted']->id])->assertSessionHasNoErrors();
    $this->post(route('pipelines.admin.stages.archive', $this->stages['new']))->assertSessionHasNoErrors();
    expect($this->stages['new']->refresh()->archived_at)->not->toBeNull();

    $deal->delete();
    $this->post(route('pipelines.admin.stages.archive', $this->stages['contacted']))->assertSessionHasErrors('stage');
});

test('a pipeline is archived once it is not the default and has no open deals', function () {
    $this->actingAs(adminUser());
    $other = Pipeline::factory()->withStages()->create();
    $deal = Deal::factory()->for($other)->create();

    $this->post(route('pipelines.admin.archive', $this->pipeline))->assertSessionHasErrors('pipeline');
    $this->post(route('pipelines.admin.archive', $other))->assertSessionHasErrors('pipeline');

    $deal->forceFill(['status' => 'lost'])->save();
    $this->post(route('pipelines.admin.archive', $other))->assertSessionHasNoErrors();
    $this->get(route('pipelines.board.show', $other))->assertNotFound();
});

test('making a pipeline the default takes it from the other', function () {
    $other = Pipeline::factory()->withStages()->create();

    $this->actingAs(adminUser())->post(route('pipelines.admin.default', $other))->assertSessionHasNoErrors();

    expect(Pipeline::query()->where('is_default', true)->pluck('id')->all())->toBe([$other->id]);
});

test('an order must name every active open stage once, and the closing stages stay last', function () {
    $this->actingAs(adminUser());
    $route = route('pipelines.admin.stages.reorder', $this->pipeline);

    $this->put($route, ['order' => [$this->stages['contacted']->id]])->assertSessionHasErrors('order');
    $this->put($route, ['order' => [$this->stages['contacted']->id, $this->stages['won']->id]])->assertSessionHasErrors('order');
    $this->put($route, ['order' => [$this->stages['contacted']->id, $this->stages['new']->id]])->assertSessionHasNoErrors();

    expect(PipelineStage::query()->where('pipeline_id', $this->pipeline->id)->orderBy('position')->pluck('key')->all())->toBe(['contacted', 'new', 'won', 'lost']);
});

test('a new pipeline has an open stage and the two closing ones', function () {
    $this->actingAs(adminUser())->post(route('pipelines.admin.store'), ['name' => 'Repairs'])->assertSessionHasNoErrors();

    $types = PipelineStage::query()->whereRelation('pipeline', 'name', 'Repairs')->get()->countBy(fn (PipelineStage $stage): string => $stage->type->value);
    expect($types[StageType::Won->value])->toBe(1)
        ->and($types[StageType::Lost->value])->toBe(1)
        ->and($types[StageType::Open->value])->toBeGreaterThan(0);
});
