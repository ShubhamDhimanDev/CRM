<?php

use App\Models\User;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Reporting\Queries\SalesDashboard;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['timezone' => 'Australia/Sydney', 'locale' => 'en_AU', 'currency' => 'AUD']);
    // 08:00 on 1 March in Sydney, still February in UTC.
    $this->travelTo(CarbonImmutable::parse('2027-02-28T21:00:00Z'));
    $this->office = salesOffice();
    $this->pipeline = Pipeline::factory()->default()->withStages()->create();
    $this->figures = fn (User $user): ?array => app(SalesDashboard::class)->handle($user);
    $this->deal = fn (string $owner = 'agent', array $values = []): Deal => Deal::factory()->for($this->pipeline)
        ->ownedBy($this->office[$owner], $this->office[$owner === 'outsider' ? 'service' : 'sales'])
        ->withValue('100.10')->create($values);
});

test('the figures are worked out from the deals a role sees', function (string $viewer, int $count, string $value) {
    ($this->deal)('agent');
    ($this->deal)('colleague');
    ($this->deal)('outsider');

    $figures = ($this->figures)($this->office[$viewer]);

    expect($figures['open'])->toMatchArray(['count' => $count, 'value' => $value])
        ->and($figures['newToday']['count'])->toBe($count)
        ->and($figures['open']['pipelines'][0]['stages'][0])->toMatchArray(['count' => $count, 'value' => $value]);
})->with([
    ['admin', 3, '300.3000'],
    ['manager', 2, '200.2000'],
    ['agent', 1, '100.1000'],
    ['accounts', 3, '300.3000'],
]);

test('the dashboard shows the figures to roles that may see them, and nothing to others', function (string $viewer, bool $isShown) {
    $this->actingAs($this->office[$viewer])->get(route('dashboard'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $page) => $page
            ->where('sections', fn ($sections): bool => collect($sections)->contains('key', 'reporting.sales') === $isShown)));
})->with([['admin', true], ['manager', true], ['agent', true], ['accounts', true], ['technician', false]]);

test('someone who sees no deals gets no figures', function () {
    expect(($this->figures)($this->office['technician']))->toBeNull();
});

test('today and this month are those of the install', function () {
    ($this->deal)(values: ['created_at' => '2027-02-28 12:59:59']);
    ($this->deal)(values: ['created_at' => '2027-02-28 13:00:00']);
    $won = fn (string $at) => ($this->deal)(values: ['status' => 'won', 'created_at' => '2027-01-01 00:00:00', 'won_at' => $at, 'closed_at' => $at]);
    $won('2027-02-28 12:59:59');
    $won('2027-02-28 13:00:00');
    $won('2027-02-28 20:00:00');

    $figures = ($this->figures)($this->office['agent']);

    expect($figures['newToday']['count'])->toBe(1)
        ->and($figures['won'])->toMatchArray(['count' => 2, 'value' => '200.2000'])
        ->and(array_column($figures['won']['months'], 'name'))->toBe(['October 2026', 'November 2026', 'December 2026', 'January 2027', 'February 2027', 'March 2027'])
        ->and(array_column($figures['won']['months'], 'count'))->toBe([0, 0, 0, 0, 1, 2]);
});

test('the numbers match the list they link to', function () {
    ($this->deal)(values: ['created_at' => '2027-02-28 12:59:59']);
    ($this->deal)();
    foreach (['2027-02-28 12:59:59', '2027-02-28 13:00:00'] as $at) {
        ($this->deal)(values: ['status' => 'won', 'created_at' => '2027-01-01 00:00:00', 'won_at' => $at, 'closed_at' => $at]);
    }
    $figures = ($this->figures)($this->office['agent']);

    $this->actingAs($this->office['agent']);
    foreach (['newToday', 'open', 'won'] as $figure) {
        $this->get($figures[$figure]['url'])->assertOk()->assertInertia(fn (Assert $page) => $page->has('rows.data', $figures[$figure]['count']));
    }
});

test('the conversion counts the deals closed in the last 30 days', function () {
    $close = fn (string $status, string $at) => ($this->deal)(values: ['status' => $status, 'closed_at' => $at]);
    $close('won', '2027-02-20 00:00:00');
    $close('lost', '2027-02-20 00:00:00');
    $close('lost', '2027-02-21 00:00:00');
    $close('won', '2027-01-01 00:00:00');

    expect(($this->figures)($this->office['agent'])['conversion'])->toBe(['won' => 1, 'closed' => 3, 'rate' => 0.3333]);
});

test('without closed deals there is no conversion rate and no average', function () {
    $figures = ($this->figures)($this->office['agent']);

    expect($figures['conversion'])->toBe(['won' => 0, 'closed' => 0, 'rate' => null])
        ->and($figures['response'])->toBe(['averageSeconds' => null, 'answered' => 0, 'waiting' => 0])
        ->and($figures['won'])->toMatchArray(['count' => 0, 'value' => '0.0000']);
});

test('the time to answer counts online leads only, and one contacted before it came in as zero', function () {
    $lead = function (string $created, ?string $contacted, LeadSource $source): void {
        $deal = ($this->deal)(values: ['created_at' => $created, 'first_contacted_at' => $contacted]);
        LeadAttribution::factory()->create(['deal_id' => $deal->id, 'source_id' => $source->id]);
    };
    $form = LeadSource::factory()->create();
    $lead('2027-02-20 10:00:00', '2027-02-20 10:10:00', $form);
    $lead('2027-02-20 10:00:00', '2027-02-20 09:00:00', $form);
    $lead('2027-02-20 10:00:00', null, $form);
    $lead('2027-02-20 10:00:00', '2027-02-21 10:00:00', LeadSource::factory()->manual()->create());

    expect(($this->figures)($this->office['agent'])['response'])->toBe(['averageSeconds' => 300, 'answered' => 2, 'waiting' => 1]);
});
