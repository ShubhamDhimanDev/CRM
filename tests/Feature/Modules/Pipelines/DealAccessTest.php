<?php

use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\LostReason;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['currency' => 'AUD']);
    $this->office = salesOffice();
    $this->pipeline = Pipeline::factory()->default()->create();
    $this->stage = PipelineStage::factory()->for($this->pipeline)->create(['position' => 1]);
    $deal = fn (string $owner, string $team, string $email): Deal => Deal::factory()
        ->for(Contact::factory()->ownedBy($this->office[$owner], $this->office[$team])->create(['email' => $email, 'email_normalized' => $email]))
        ->ownedBy($this->office[$owner], $this->office[$team])
        ->inStage($this->stage)
        ->withValue('100.00')
        ->create();

    $this->deals = [
        'agent' => $deal('agent', 'sales', 'findme.agent@example.com'),
        'colleague' => $deal('colleague', 'sales', 'findme.colleague@example.com'),
        'outsider' => $deal('outsider', 'service', 'findme.outsider@example.com'),
    ];
});

dataset('who sees which deals', [
    'an admin sees all' => ['admin', ['agent', 'colleague', 'outsider']],
    'a manager sees the team' => ['manager', ['agent', 'colleague']],
    'an agent sees their own' => ['agent', ['agent']],
    'accounts sees all' => ['accounts', ['agent', 'colleague', 'outsider']],
]);

test('the list, the board and the pages of deals show a role only its deals', function (string $viewer, array $visible) {
    $user = $this->office[$viewer];
    $expected = collect($visible)->map(fn (string $key): int => $this->deals[$key]->id)->sort()->values()->all();
    $ids = fn (iterable $rows): array => collect($rows)->pluck('id')->sort()->values()->all();

    $this->actingAs($user)->get(route('deals.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('rows.data', fn ($rows): bool => $ids($rows) === $expected));

    $this->get(route('pipelines.board.show', $this->pipeline))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('columns.0.cards', fn ($cards): bool => $ids($cards) === $expected)
            ->where('columns.0.count', count($visible))
            ->where('columns.0.value', fn (string $value): bool => (float) $value === 100.0 * count($visible)));

    expect($ids($this->getJson(route('pipelines.board.column', [$this->pipeline, $this->stage]))->assertOk()->json('cards')))->toBe($expected);

    foreach ($this->deals as $key => $deal) {
        $this->get(route('deals.show', $deal))->assertStatus(in_array($key, $visible, true) ? 200 : 403);
    }
})->with('who sees which deals');

test('quick search finds a role only its deals and contacts', function (string $viewer, array $visible) {
    $groups = collect($this->actingAs($this->office[$viewer])->getJson(route('platform.search', ['term' => 'findme']))->assertOk()->json('groups'));
    $found = json_encode($groups, JSON_THROW_ON_ERROR);

    expect($groups)->not->toBeEmpty();

    foreach (array_keys($this->deals) as $key) {
        expect(str_contains($found, "findme.{$key}@example.com"))->toBe(in_array($key, $visible, true));
    }
})->with('who sees which deals');

test('the export holds the deals the user sees, and only for those who may export', function (string $viewer, int $status, array $visible) {
    $response = $this->actingAs($this->office[$viewer])->post(route('deals.export'))->assertStatus($status);

    if ($status === 200) {
        $csv = $response->streamedContent();

        expect(exportedRows($csv))->toHaveCount(count($visible));

        foreach ($this->deals as $key => $deal) {
            expect(str_contains($csv, $deal->title))->toBe(in_array($key, $visible, true));
        }
    }
})->with([
    'an admin exports all' => ['admin', 200, ['agent', 'colleague', 'outsider']],
    'a manager exports the team' => ['manager', 200, ['agent', 'colleague']],
    'an agent may not export' => ['agent', 403, []],
    'accounts may not export' => ['accounts', 403, []],
]);

test('a field technician without deal access is refused everywhere', function () {
    $this->actingAs($this->office['technician']);

    $this->get(route('deals.index'))->assertForbidden();
    $this->post(route('deals.export'))->assertForbidden();
    $this->get(route('pipelines.board.show', $this->pipeline))->assertForbidden();
    $this->getJson(route('pipelines.board.column', [$this->pipeline, $this->stage]))->assertForbidden();
    $this->get(route('deals.show', $this->deals['agent']))->assertForbidden();
});

test('a guest is sent to the sign-in page', function () {
    $this->get(route('deals.index'))->assertRedirect(route('login'));
    $this->patch(route('deals.stage', $this->deals['agent']), ['stage_id' => $this->stage->id])->assertRedirect(route('login'));
});

test('nobody changes a deal outside their access', function (string $user, string $deal) {
    $deal = $this->deals[$deal];
    $next = PipelineStage::factory()->for($this->pipeline)->create(['position' => 2]);
    PipelineStage::factory()->for($this->pipeline)->won()->create(['position' => 3]);
    PipelineStage::factory()->for($this->pipeline)->lost()->create(['position' => 4]);
    $before = $deal->refresh()->getAttributes();

    $this->actingAs($this->office[$user]);
    $this->put(route('deals.update', $deal), ['title' => 'Changed', 'priority' => 'normal'])->assertForbidden();
    $this->patch(route('deals.stage', $deal), ['stage_id' => $next->id])->assertForbidden();
    $this->patch(route('deals.pipeline', $deal), ['pipeline_id' => $this->pipeline->id])->assertForbidden();
    $this->post(route('deals.won', $deal), ['value' => '1'])->assertForbidden();
    $this->post(route('deals.lost', $deal), ['lost_reason_id' => LostReason::factory()->create()->id])->assertForbidden();
    $this->put(route('deals.owner', $deal), ['owner_id' => $this->office[$user]->id])->assertForbidden();
    $this->delete(route('deals.destroy', $deal))->assertForbidden();

    expect($deal->refresh()->getAttributes())->toEqual($before);
})->with([
    'an agent and a colleague' => ['agent', 'colleague'],
    'a manager and another team' => ['manager', 'outsider'],
    'accounts, who only read' => ['accounts', 'agent'],
]);

test('an agent changes their own deal but cannot give it away', function () {
    $deal = $this->deals['agent'];
    $this->actingAs($this->office['agent']);

    $this->put(route('deals.update', $deal), ['title' => 'New fence', 'value' => '250', 'priority' => 'high'])
        ->assertSessionHasNoErrors()->assertRedirect(route('deals.show', $deal));
    $this->put(route('deals.owner', $deal), ['owner_id' => $this->office['colleague']->id])->assertForbidden();

    expect($deal->refresh()->title)->toBe('New fence')
        ->and($deal->value?->storageValue())->toBe('250.0000')
        ->and($deal->owner_id)->toBe($this->office['agent']->id);
});

test('a manager who gives a deal to another team ends on the list, as they no longer see it', function () {
    $deal = $this->deals['agent'];

    $this->actingAs($this->office['manager'])
        ->put(route('deals.owner', $deal), ['owner_id' => $this->office['outsider']->id, 'team_id' => $this->office['service']->id])
        ->assertRedirect(route('deals.index'));

    expect($deal->refresh()->owner_id)->toBe($this->office['outsider']->id);
    $this->get(route('deals.show', $deal))->assertForbidden();
});

test('only those who may reopen deals reopen a lost one', function () {
    $deal = Deal::factory()->ownedBy($this->office['agent'], $this->office['sales'])->inStage(PipelineStage::factory()->for($this->pipeline)->lost()->create(['position' => 5]))->lost()->create();

    $this->actingAs($this->office['agent'])->post(route('deals.reopen', $deal), ['stage_id' => $this->stage->id])->assertForbidden();
    expect($deal->refresh()->status)->toBe(DealStatus::Lost);

    $this->actingAs($this->office['manager'])->post(route('deals.reopen', $deal), ['stage_id' => $this->stage->id])->assertSessionHasNoErrors();
    expect($deal->refresh()->status)->toBe(DealStatus::Open)
        ->and($deal->stage_id)->toBe($this->stage->id);
});

test('a filter for a colleague\'s deals finds nothing', function () {
    $filters = fn (string $owner): array => ['filters' => [['filter' => 'owner', 'operator' => 'is_any_of', 'value' => [(string) $this->office[$owner]->id]]]];

    $this->actingAs($this->office['agent']);
    $this->get(route('deals.index', $filters('colleague')))->assertInertia(fn (Assert $page) => $page->has('rows.data', 0));
    $this->get(route('deals.index', $filters('agent')))->assertInertia(fn (Assert $page) => $page->has('rows.data', 1));
});
