<?php

use App\Models\User;
use App\Modules\Leads\Actions\AssignLead;
use App\Modules\Leads\Data\Settings\LeadAssignmentSettings;
use App\Modules\Leads\Models\AssignmentRule;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Models\Team;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->pipeline = Pipeline::factory()->default()->withStages()->create();
    $this->assign = fn (?int $except = null): ?int => app(AssignLead::class)->handle(Deal::factory()->for($this->pipeline)->create(), $except)->owner_id;
});

test('leads go round the people of a rule in order', function () {
    [$ada, $bea, $cid] = User::factory()->count(3)->create()->modelKeys();
    AssignmentRule::factory()->rotating(User::query()->findMany([$ada, $bea, $cid])->all())->create();

    expect([($this->assign)(), ($this->assign)(), ($this->assign)(), ($this->assign)()])->toBe([$ada, $bea, $cid, $ada]);
});

test('a deactivated user is passed over and does not break the turn', function () {
    [$ada, $bea, $cid] = User::factory()->count(3)->create()->all();
    AssignmentRule::factory()->rotating([$ada, $bea, $cid])->create();

    expect(($this->assign)())->toBe($ada->id);
    $bea->forceFill(['deactivated_at' => now()])->save();
    expect(($this->assign)())->toBe($cid->id);

    $cid->forceFill(['deactivated_at' => now()])->save();
    expect(($this->assign)())->toBe($ada->id)
        ->and(($this->assign)())->toBe($ada->id);

    $bea->forceFill(['deactivated_at' => null])->save();
    expect(($this->assign)())->toBe($bea->id);
});

test('two leads at the same time go to two people', function () {
    [$ada, $bea] = User::factory()->count(2)->create()->all();
    $rule = AssignmentRule::factory()->rotating([$ada, $bea])->create();
    $isTaken = false;

    // Another lead takes the first turn right after this one has read the rules.
    DB::listen(function (QueryExecuted $query) use (&$isTaken, $rule, $ada): void {
        if (! $isTaken && preg_match('/from [`"]assignment_rules[`"] where [`"]is_active/', $query->sql) === 1) {
            $isTaken = true;
            DB::table('assignment_rules')->where('id', $rule->id)->update(['last_assigned_user_id' => $ada->id]);
        }
    });

    expect(($this->assign)())->toBe($bea->id)->and($isTaken)->toBeTrue();
});

test('the first matching rule with an active user decides', function () {
    [$gone, $second, $third] = User::factory()->count(3)->create()->all();
    $gone->forceFill(['deactivated_at' => now()])->save();
    $source = LeadSource::factory()->create();
    AssignmentRule::factory()->fixed(User::factory()->create())->inactive()->create(['position' => 1]);
    AssignmentRule::factory()->fixed(User::factory()->create())->create(['position' => 2, 'archived_at' => now()]);
    AssignmentRule::factory()->fixed(User::factory()->create())->create(['position' => 3, 'conditions' => ['sources' => [LeadSource::factory()->create()->id]]]);
    AssignmentRule::factory()->fixed($gone)->create(['position' => 4]);
    AssignmentRule::factory()->fixed($second)->create(['position' => 5, 'conditions' => ['sources' => [$source->id], 'channels' => ['paid_social']]]);
    AssignmentRule::factory()->fixed($third)->create(['position' => 6]);
    $deal = Deal::factory()->for($this->pipeline)->create();
    LeadAttribution::factory()->create(['deal_id' => $deal->id, 'source_id' => $source->id, 'channel' => 'paid_social']);

    expect(app(AssignLead::class)->handle($deal)->owner_id)->toBe($second->id)
        ->and(($this->assign)())->toBe($third->id);
});

test('the team of the rule wins over that of the user, unless it is archived', function () {
    $own = Team::factory()->create();
    $user = User::factory()->create(['primary_team_id' => $own->id]);
    $team = Team::factory()->create();
    AssignmentRule::factory()->fixed($user)->create(['team_id' => $team->id]);
    $assign = fn (): ?int => app(AssignLead::class)->handle(Deal::factory()->for($this->pipeline)->create())->team_id;

    expect($assign())->toBe($team->id);
    $team->forceFill(['archived_at' => now()])->save();
    expect($assign())->toBe($own->id);
});

test('without a matching rule the default owner and team get the lead', function () {
    $owner = User::factory()->create();
    $team = Team::factory()->create();
    storeSettings(LeadAssignmentSettings::class, ['default_owner_id' => $owner->id, 'default_team_id' => $team->id]);

    $deal = app(AssignLead::class)->handle(Deal::factory()->for($this->pipeline)->create());

    expect($deal->owner_id)->toBe($owner->id)->and($deal->team_id)->toBe($team->id);
});

test('without a rule and an active default owner a lead stays unassigned', function (Closure $settings) {
    storeSettings(LeadAssignmentSettings::class, $settings());

    expect(($this->assign)())->toBeNull();
})->with([
    'none set' => [fn (): array => []],
    'deactivated' => [fn (): array => ['default_owner_id' => User::factory()->create(['deactivated_at' => now()])->id]],
    'only a team' => [fn (): array => ['default_team_id' => Team::factory()->create()->id]],
]);

test('passing a lead on leaves out who has it', function () {
    [$ada, $bea] = User::factory()->count(2)->create()->all();
    $rule = AssignmentRule::factory()->rotating([$ada, $bea])->create();

    expect(($this->assign)($ada->id))->toBe($bea->id);
    $rule->users()->detach($bea->id);
    expect(($this->assign)($ada->id))->toBeNull();
});
