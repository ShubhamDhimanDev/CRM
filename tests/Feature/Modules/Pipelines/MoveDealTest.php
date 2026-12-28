<?php

use App\Modules\Activities\Enums\TaskStatus;
use App\Modules\Activities\Models\Task;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Actions\AdvanceDealToPurpose;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Enums\StageType;
use App\Modules\Pipelines\Events\DealLost;
use App\Modules\Pipelines\Events\DealStageChanged;
use App\Modules\Pipelines\Events\DealWon;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\DealStageChange;
use App\Modules\Pipelines\Models\LostReason;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Models\CustomField;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['currency' => 'AUD']);
    $this->pipeline = Pipeline::factory()->default()->withStages()->create();
    $this->stages = PipelineStage::query()->where('pipeline_id', $this->pipeline->id)->get()->keyBy('key');
    $this->deal = Deal::factory()->inStage($this->stages['new'])->create();
    $this->user = adminUser();
    $this->actingAs($this->user);
});

test('moving a deal writes its history once', function () {
    Event::fake([DealStageChanged::class]);
    $this->travel(5)->minutes();

    $this->patch(route('deals.stage', $this->deal), ['stage_id' => $this->stages['contacted']->id])->assertSessionHasNoErrors();
    $this->patch(route('deals.stage', $this->deal), ['stage_id' => $this->stages['contacted']->id])->assertSessionHasNoErrors();

    $change = DealStageChange::query()->where('deal_id', $this->deal->id)->sole();
    expect($this->deal->refresh()->stage_id)->toBe($this->stages['contacted']->id)
        ->and($this->deal->stage_entered_at->equalTo($change->changed_at))->toBeTrue()
        ->and($change->from_stage_id)->toBe($this->stages['new']->id)
        ->and($change->changed_by)->toBe($this->user->id);
    Event::assertDispatchedTimes(DealStageChanged::class, 1);
});

test('a deal cannot be dragged into won or lost, another pipeline or an archived stage', function (Closure $stage) {
    $this->patch(route('deals.stage', $this->deal), ['stage_id' => $stage->call($this)->id])->assertSessionHasErrors('stage_id');

    expect($this->deal->refresh()->stage_id)->toBe($this->stages['new']->id);
})->with([
    'won' => [fn () => $this->stages['won']],
    'lost' => [fn () => $this->stages['lost']],
    'another pipeline' => [fn () => PipelineStage::factory()->create()],
    'archived' => [fn () => PipelineStage::factory()->for($this->pipeline)->archived()->create()],
]);

test('a stage asks for its required fields and takes them with the move', function () {
    $field = CustomField::factory()->forEntity(Deal::ALIAS)->text()->create();
    $stage = PipelineStage::factory()->for($this->pipeline)->requiring(['value', "cf.{$field->key}"])->create(['position' => 1]);

    $this->patch(route('deals.stage', $this->deal), ['stage_id' => $stage->id])->assertSessionHasErrors(['value', "custom_fields.{$field->key}"]);
    $this->patch(route('deals.stage', $this->deal), ['stage_id' => $stage->id, 'value' => '90'])->assertSessionHasErrors("custom_fields.{$field->key}");
    expect($this->deal->refresh()->value)->toBeNull();

    $this->patch(route('deals.stage', $this->deal), ['stage_id' => $stage->id, 'value' => '90', 'custom_fields' => [$field->key => 'Oak']])->assertSessionHasNoErrors();
    expect($this->deal->refresh()->stage_id)->toBe($stage->id)
        ->and($this->deal->value?->storageValue())->toBe('90.0000')
        ->and($this->deal->customFields()[$field->key])->toBe('Oak');
});

test('winning a deal stores its value and closes its open tasks', function () {
    Event::fake([DealWon::class]);
    $task = Task::factory()->about($this->deal)->create();

    $this->post(route('deals.won', $this->deal), [])->assertSessionHasErrors('value');
    $this->post(route('deals.won', $this->deal), ['value' => '-5'])->assertSessionHasErrors('value');
    $this->post(route('deals.won', $this->deal), ['value' => '1250.505'])->assertSessionHasNoErrors();

    $this->deal->refresh();
    expect($this->deal->status)->toBe(DealStatus::Won)
        ->and($this->deal->stage_id)->toBe($this->stages['won']->id)
        ->and($this->deal->value?->storageValue())->toBe('1250.5100')
        ->and($this->deal->won_at)->not->toBeNull()
        ->and($this->deal->closed_at?->equalTo($this->deal->won_at))->toBeTrue()
        ->and($task->refresh()->status)->toBe(TaskStatus::Cancelled);
    Event::assertDispatchedTimes(DealWon::class, 1);
});

test('a closed deal cannot be moved or closed again', function (string $status) {
    $deal = $status === 'won' ? Deal::factory()->for($this->pipeline)->won()->create() : Deal::factory()->for($this->pipeline)->lost()->create();
    $before = $deal->refresh()->getAttributes();

    $this->patch(route('deals.stage', $deal), ['stage_id' => $this->stages['contacted']->id, 'value' => '7'])->assertSessionHasErrors('deal');
    $this->patch(route('deals.pipeline', $deal), ['pipeline_id' => Pipeline::factory()->withStages()->create()->id])->assertSessionHasErrors('deal');
    $this->post(route('deals.won', $deal), ['value' => '7'])->assertSessionHasErrors('deal');
    $this->post(route('deals.lost', $deal), ['lost_reason_id' => LostReason::factory()->create()->id])->assertSessionHasErrors('deal');

    expect($deal->refresh()->getAttributes())->toEqual($before);
})->with(['won', 'lost']);

test('losing a deal takes an active reason, and a note where the reason asks for one', function () {
    Event::fake([DealLost::class]);
    $archived = LostReason::factory()->create(['archived_at' => now()]);
    $other = LostReason::factory()->create(['requires_note' => true]);

    $this->post(route('deals.lost', $this->deal), [])->assertSessionHasErrors('lost_reason_id');
    $this->post(route('deals.lost', $this->deal), ['lost_reason_id' => $archived->id])->assertSessionHasErrors('lost_reason_id');
    $this->post(route('deals.lost', $this->deal), ['lost_reason_id' => $other->id, 'lost_note' => '  '])->assertSessionHasErrors('lost_note');
    $this->post(route('deals.lost', $this->deal), ['lost_reason_id' => $other->id, 'lost_note' => 'Moved away'])->assertSessionHasNoErrors();

    expect($this->deal->refresh()->status)->toBe(DealStatus::Lost)
        ->and($this->deal->lost_reason_id)->toBe($other->id)
        ->and($this->deal->lost_note)->toBe('Moved away')
        ->and($this->deal->closed_at)->not->toBeNull();
    Event::assertDispatchedTimes(DealLost::class, 1);
});

test('a reopened deal has nothing left of being lost', function () {
    $deal = Deal::factory()->for($this->pipeline)->lost()->create(['lost_note' => 'Too dear']);

    $this->post(route('deals.reopen', $deal), ['stage_id' => $this->stages['won']->id])->assertSessionHasErrors('stage_id');
    $this->post(route('deals.reopen', $deal), ['stage_id' => $this->stages['contacted']->id])->assertSessionHasNoErrors();

    expect($deal->refresh()->only(['status', 'stage_id', 'lost_reason_id', 'lost_note', 'lost_at', 'closed_at']))->toBe([
        'status' => DealStatus::Open,
        'stage_id' => $this->stages['contacted']->id,
        'lost_reason_id' => null,
        'lost_note' => null,
        'lost_at' => null,
        'closed_at' => null,
    ]);
});

test('a won deal is not reopened, nor one of an archived pipeline', function () {
    $won = Deal::factory()->for($this->pipeline)->won()->create();
    $pipeline = Pipeline::factory()->withStages()->create();
    $lost = Deal::factory()->for($pipeline)->lost()->create();
    $pipeline->forceFill(['archived_at' => now()])->save();
    $open = PipelineStage::query()->where('pipeline_id', $pipeline->id)->where('type', StageType::Open)->firstOrFail();

    $this->actingAs(userWithPermissions(['pipelines.deal.view.all', 'pipelines.deal.reopen.all']));
    $this->post(route('deals.reopen', $won), ['stage_id' => $this->stages['new']->id])->assertSessionHasErrors('deal');
    $this->post(route('deals.reopen', $lost), ['stage_id' => $open->id])->assertSessionHasErrors('deal');
});

test('a deal moves to the first open stage of another pipeline', function () {
    $other = Pipeline::factory()->withStages()->create();

    $this->patch(route('deals.pipeline', $this->deal), ['pipeline_id' => $other->id])->assertSessionHasNoErrors();

    expect($this->deal->refresh()->pipeline_id)->toBe($other->id)
        ->and($this->deal->stage->key)->toBe('new');
    $this->patch(route('deals.pipeline', $this->deal), ['pipeline_id' => Pipeline::factory()->archived()->withStages()->create()->id])->assertSessionHasErrors('pipeline_id');
});

test('an event moves a deal forward to the stage with its purpose, never back', function () {
    $stage = PipelineStage::factory()->for($this->pipeline)->create(['position' => 5, 'purpose' => 'scheduling.booked']);
    $later = PipelineStage::factory()->for($this->pipeline)->create(['position' => 6]);
    $advance = app(AdvanceDealToPurpose::class);

    expect($advance->handle($this->deal, 'scheduling.booked'))->toBeTrue()
        ->and($this->deal->refresh()->stage_id)->toBe($stage->id)
        ->and($advance->handle($this->deal, 'scheduling.booked'))->toBeFalse();

    $ahead = Deal::factory()->inStage($later)->create();
    expect($advance->handle($ahead, 'scheduling.booked'))->toBeFalse()
        ->and($ahead->refresh()->stage_id)->toBe($later->id)
        ->and($advance->handle($ahead, 'quotes.sent'))->toBeFalse();
});

test('a deal takes no value that is not an amount', function (string $value) {
    $this->put(route('deals.update', $this->deal), ['title' => 'Fence', 'priority' => 'normal', 'value' => $value])->assertSessionHasErrors('value');
})->with(['abc', '-1', '1,250', '99999999999999999999']);

test('a deleted deal is gone from its page and the board', function () {
    $this->delete(route('deals.destroy', $this->deal))->assertRedirect(route('deals.index'));

    $this->assertSoftDeleted($this->deal);
    $this->get(route('deals.show', $this->deal->id))->assertNotFound();
    expect($this->getJson(route('pipelines.board.column', [$this->pipeline, $this->stages['new']]))->json('cards'))->toBe([]);
});

test('the board pages through a long column without gaps, also for deals of the same moment', function () {
    $this->freezeSecond();
    $contact = Contact::factory()->create();
    Deal::factory()->count(29)->for($contact)->inStage($this->stages['new'])->create(['stage_entered_at' => now()]);
    $column = route('pipelines.board.column', [$this->pipeline, $this->stages['new']]);

    $first = $this->getJson($column)->json();
    $second = $this->getJson($column.'?cursor='.$first['nextCursor'])->json();

    $ids = [...array_column($first['cards'], 'id'), ...array_column($second['cards'], 'id')];
    expect($ids)->toHaveCount(30)
        ->and(array_unique($ids))->toHaveCount(30)
        ->and($second['nextCursor'])->toBeNull();
});
