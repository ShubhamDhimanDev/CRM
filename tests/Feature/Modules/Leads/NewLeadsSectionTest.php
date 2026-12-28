<?php

use App\Models\User;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Queries\NewLeads;
use App\Modules\Pipelines\Enums\DealPriority;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Contracts\DashboardRegistry;
use App\Modules\Platform\Models\Team;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
| The "New leads" section of the dashboard (`leads.new`): the latest open
| deals the user may see.
*/

/**
 * The section's props as the dashboard sends them; null when it is not there.
 *
 * @return array<string, mixed>|null
 */
function newLeadsFor(User $user): ?array
{
    return collect(app(DashboardRegistry::class)->forUser($user))->firstWhere('key', 'leads.new')['props'] ?? null;
}

/**
 * @return list<int>
 */
function newLeadIds(User $user): array
{
    return array_column(newLeadsFor($user)['leads'] ?? [], 'id');
}

it('sends the section to the dashboard after the page has opened', function () {
    $user = userWithPermissions(['pipelines.deal.view.own']);
    $deal = Deal::factory()->ownedBy($user)->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('hasSections', true)
            ->missing('sections')
            ->loadDeferredProps(fn (Assert $page) => $page
                ->where('sections.0.key', 'leads.new')
                ->where('sections.0.component', 'leads/new-leads')
                ->where('sections.0.props.leads.0.id', $deal->id)));
});

it('describes a lead with its contact, stage, source, priority and arrival', function () {
    $user = userWithPermissions(['pipelines.deal.view.own']);
    $deal = Deal::factory()->ownedBy($user)->create(['priority' => DealPriority::High, 'created_at' => '2026-05-04 03:02:01']);
    LeadAttribution::factory()->for(LeadSource::factory()->state(['name' => 'Spring campaign']), 'source')->create(['deal_id' => $deal->id]);

    expect(newLeadsFor($user))->toMatchArray([
        'total' => 1,
        'leads' => [[
            'id' => $deal->id,
            'title' => $deal->title,
            'contact' => $deal->contact->display_name,
            'stage' => $deal->stage->name,
            'source' => 'Spring campaign',
            'band' => null,
            'isIncomplete' => false,
            'priority' => 'high',
            'value' => null,
            'createdAt' => '2026-05-04T03:02:01+00:00',
        ]],
    ]);
});

it('shows a deal without attribution with no source', function () {
    $user = userWithPermissions(['pipelines.deal.view.own']);
    Deal::factory()->ownedBy($user)->create();

    expect(newLeadsFor($user)['leads'][0]['source'])->toBeNull();
});

it('lists the latest open deals first and leaves out won, lost and deleted ones', function () {
    $user = userWithPermissions(['pipelines.deal.view.own']);
    $mine = Deal::factory()->ownedBy($user);
    $old = $mine->create(['created_at' => now()->subDays(3)]);
    $new = $mine->create(['created_at' => now()->subHour()]);
    $mine->won()->create();
    $mine->lost()->create();
    $mine->create()->delete();

    expect(newLeadIds($user))->toBe([$new->id, $old->id])
        ->and(newLeadsFor($user)['total'])->toBe(2);
});

it('sends a limited number of leads and counts them all', function () {
    $user = userWithPermissions(['pipelines.deal.view.own']);
    Deal::factory()->count(NewLeads::LIMIT + 2)->for(Pipeline::factory()->withStages())->ownedBy($user)->create();

    expect(newLeadIds($user))->toHaveCount(NewLeads::LIMIT)
        ->and(newLeadsFor($user)['total'])->toBe(NewLeads::LIMIT + 2);
});

it('hides and does not count the deals of others from someone who sees only their own', function () {
    $viewer = userWithPermissions(['pipelines.deal.view.own']);
    $colleague = User::factory()->create();
    $team = Team::factory()->withMembers([$viewer, $colleague])->create();
    $own = Deal::factory()->ownedBy($viewer, $team)->create();
    Deal::factory()->ownedBy($colleague, $team)->create();
    Deal::factory()->inTeam($team)->create();

    expect(newLeadIds($viewer))->toBe([$own->id])
        ->and(newLeadsFor($viewer)['total'])->toBe(1);
});

it('hides the deals of other teams from someone who sees those of their team', function () {
    $viewer = userWithPermissions(['pipelines.deal.view.team']);
    $teammate = User::factory()->create();
    $outsider = User::factory()->create();
    $team = Team::factory()->withMembers([$viewer, $teammate])->create();
    $otherTeam = Team::factory()->withMembers([$outsider])->create();
    $teamDeal = Deal::factory()->ownedBy($teammate, $team)->create();
    Deal::factory()->ownedBy($outsider, $otherTeam)->create();

    expect(newLeadIds($viewer))->toBe([$teamDeal->id]);
});

it('leaves the section out for someone who may not see deals', function () {
    Deal::factory()->create();

    expect(newLeadsFor(User::factory()->create()))->toBeNull();
});

it('reads the leads with the same number of queries however many there are', function () {
    $user = userWithPermissions(['pipelines.deal.view.own']);
    $queries = function (int $deals) use ($user): int {
        Deal::factory()->count($deals)->ownedBy($user)->create()
            ->each(fn (Deal $deal) => LeadAttribution::factory()->create(['deal_id' => $deal->id]));
        newLeadsFor($user);
        DB::flushQueryLog();
        DB::enableQueryLog();
        newLeadsFor($user);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    expect($queries(1))->toBe($queries(6));
});
