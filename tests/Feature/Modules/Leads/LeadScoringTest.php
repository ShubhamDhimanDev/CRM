<?php

use App\Modules\Activities\Actions\LogCall;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Activities\Enums\CallDirection;
use App\Modules\Activities\Enums\CallOutcome;
use App\Modules\Communications\Events\InboundEmailReceived;
use App\Modules\Communications\Models\Email;
use App\Modules\Communications\Models\EmailThread;
use App\Modules\Leads\Actions\AlertHighScore;
use App\Modules\Leads\Actions\ScoreLeads;
use App\Modules\Leads\Data\Settings\LeadScoringSettings;
use App\Modules\Leads\Events\LeadCaptured;
use App\Modules\Leads\Jobs\RefreshLeadScores;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadScore;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Queries\ScoreForDeal;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Actions\ApplyPack;
use App\Modules\Platform\Actions\SaveCustomFieldValues;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\CustomField;
use App\Modules\Platform\Models\Setting;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Modules\Communications\Fixtures\FakeSmsService;

beforeEach(function () {
    $this->office = salesOffice();
    $this->pipeline = Pipeline::factory()->default()->withStages()->create();
    $this->lead = function (string $channel = 'direct', array $deal = []): Deal {
        $lead = Deal::factory()->for($this->pipeline)->ownedBy($this->office['agent'], $this->office['sales'])->create($deal);
        LeadAttribution::factory()->create(['deal_id' => $lead->id, 'channel' => $channel]);

        return $lead;
    };
    $this->useRules = fn (array ...$rules) => storeSettings(LeadScoringSettings::class, ['rules' => array_map(
        fn (array $rule): array => ['kind' => 'channel', 'field' => null, 'values' => [], 'at_least' => null, 'points' => 10, ...$rule],
        $rules,
    )]);
    $this->score = fn (Deal ...$leads): array => app(ScoreLeads::class)->handle(Deal::query()->whereKey(array_column($leads, 'id'))->get());
    $this->told = fn (): array => DatabaseNotification::query()->where('data->type_key', AlertHighScore::TYPE)->pluck('notifiable_id')->all();
});

test('the points of every rule that fits are added up and decide the band', function () {
    $source = LeadSource::factory()->create(['name' => 'Spring form']);
    $lead = ($this->lead)('paid_search');
    LeadAttribution::query()->where('deal_id', $lead->id)->update(['source_id' => $source->id]);
    ($this->useRules)(
        ['values' => ['paid_search', 'referral'], 'points' => 20],
        ['kind' => 'source', 'values' => [(string) $source->id], 'points' => 15],
        ['values' => ['referral'], 'points' => 50],
    );

    ($this->score)($lead);

    expect(app(ScoreForDeal::class)->handle($lead))->toMatchArray([
        'score' => 35,
        'band' => ['key' => 'warm', 'label' => 'Warm', 'rank' => 1],
    ])->and(array_column(LeadScore::query()->sole()->reasons, 'points'))->toBe([20, 15])
        ->and(LeadScore::query()->sole()->reasons[1]['label'])->toBe('Spring form');
});

test('a score stays between 0 and 100', function (int $points, int $score, string $band) {
    $lead = ($this->lead)('referral');
    ($this->useRules)(['values' => ['referral'], 'points' => $points], ['values' => ['referral'], 'points' => $points]);

    ($this->score)($lead);

    expect(LeadScore::query()->sole())->score->toBe($score)->band->toBe($band);
})->with([[80, 100, 'hot'], [-40, 0, 'cold'], [30, 60, 'hot']]);

test('saving the fields of a deal scores it again', function () {
    CustomField::factory()->forEntity(Deal::ALIAS)->select(['today', 'later'])->create(['key' => 'urgency', 'label' => 'Urgency']);
    CustomField::factory()->forEntity(Deal::ALIAS)->number()->create(['key' => 'quantity', 'label' => 'Quantity']);
    ($this->useRules)(
        ['kind' => 'field', 'field' => 'urgency', 'values' => ['today'], 'points' => 30],
        ['kind' => 'field', 'field' => 'quantity', 'at_least' => 4, 'points' => 15],
        ['kind' => 'field', 'field' => 'gone', 'values' => ['x'], 'points' => 50],
    );
    $lead = ($this->lead)();

    app(SaveCustomFieldValues::class)->handle($lead, ['urgency' => 'today', 'quantity' => 4]);
    expect(LeadScore::query()->sole()->score)->toBe(45);

    app(SaveCustomFieldValues::class)->handle($lead->fresh(), ['urgency' => 'later', 'quantity' => 3]);
    expect(LeadScore::query()->sole())->score->toBe(0)->reasons->toBe([]);
});

test('a customer who responds gets points once for each kind of response', function () {
    ($this->useRules)(
        ['kind' => 'response', 'values' => ['email', 'enquiry'], 'points' => 30],
        ['kind' => 'response', 'values' => ['call'], 'points' => 20],
    );
    $lead = ($this->lead)();
    $call = fn (CallOutcome $outcome) => app(LogCall::class)->handle($this->office['agent'], app(TimelineTargetRegistry::class)->find(Deal::ALIAS), $lead, CallDirection::Outbound, $outcome);

    $call(CallOutcome::NoAnswer);
    expect(LeadScore::query()->sole()->score)->toBe(0);

    $call(CallOutcome::Connected);
    $call(CallOutcome::Connected);
    expect(LeadScore::query()->sole()->score)->toBe(20);

    $thread = EmailThread::factory()->create(['context_type' => Deal::ALIAS, 'context_id' => $lead->id]);
    $email = Email::factory()->for($thread, 'thread')->create();
    InboundEmailReceived::dispatch($email->id, $thread->id, $lead->contact_id, Deal::ALIAS, $lead->id, false);
    expect(LeadScore::query()->sole()->score)->toBe(50);
});

test('a closed deal keeps its score, and nothing is scored while scoring is off', function () {
    ($this->useRules)(['values' => ['referral'], 'points' => 40]);
    $lost = ($this->lead)('referral', ['status' => 'lost']);
    LeadScore::factory()->create(['deal_id' => $lost->id, 'score' => 10]);
    ($this->score)($lost);
    expect(LeadScore::query()->sole()->score)->toBe(10);

    Setting::query()->where('group', LeadScoringSettings::group())->update(['payload' => ['enabled' => false]]);
    app(Settings::class)->forget();
    ($this->score)(($this->lead)('referral'));
    expect(LeadScore::query()->count())->toBe(1);
});

test('the managers of the team are told once when a lead becomes hot', function () {
    ($this->useRules)(['values' => ['referral'], 'points' => 70]);
    $lead = ($this->lead)('referral');

    LeadCaptured::dispatch($lead->id, 0, true);
    expect(($this->told)())->toBe([$this->office['manager']->id]);

    // Cooler and hot again: they know this lead already.
    LeadAttribution::query()->update(['channel' => 'direct']);
    LeadCaptured::dispatch($lead->id, 0, true);
    expect(LeadScore::query()->sole()->band)->toBe('cold');
    LeadAttribution::query()->update(['channel' => 'referral']);
    LeadCaptured::dispatch($lead->id, 0, true);

    expect(LeadScore::query()->sole()->band)->toBe('hot')
        ->and(($this->told)())->toHaveCount(1);
});

test('a hot lead reaches the phone of the manager by SMS, once they gave a number', function (?string $phone, array $sentTo) {
    $sms = FakeSmsService::register();
    $this->office['manager']->update(['phone' => $phone]);
    ($this->useRules)(['values' => ['referral'], 'points' => 70]);

    LeadCaptured::dispatch(($this->lead)('referral')->id, 0, true);

    expect(array_column($sms->sent, 'to'))->toBe($sentTo);
})->with(['a number' => ['+61400000009', ['+61400000009']], 'no number' => [null, []]]);

test('a hot lead of a team without a manager goes to the owners', function () {
    $owner = staffMember(DefaultRole::Owner);
    ($this->useRules)(['values' => ['referral'], 'points' => 70]);
    $lead = ($this->lead)('referral');
    $lead->forceFill(['team_id' => $this->office['service']->id])->save();

    LeadCaptured::dispatch($lead->id, 0, true);

    expect(($this->told)())->toBe([$owner->id]);
});

test('nobody is told about a lead that needs no alert', function (Closure $change) {
    ($this->useRules)(['values' => ['referral'], 'points' => 70], ['values' => ['warm_channel'], 'points' => 40]);
    $lead = ($this->lead)('referral');
    $change->call($this, $lead);

    LeadCaptured::dispatch($lead->id, 0, true);

    expect(LeadScore::query()->sole()->band)->not->toBe('cold')
        ->and(($this->told)())->toBe([]);
})->with([
    'in a band without alerts' => [fn () => LeadAttribution::query()->update(['channel' => 'warm_channel'])],
    'typed in by the manager' => [fn (Deal $lead) => $lead->forceFill(['created_by' => $this->office['manager']->id])->save()],
    'imported' => [fn (Deal $lead) => LeadAttribution::query()->update(['source_id' => LeadSource::factory()->import()->create()->id])],
]);

test('new rules score every open deal again without an alert', function () {
    $lead = ($this->lead)('referral');
    ($this->score)($lead);
    $values = LeadScoringSettings::defaults();
    $values['rules'][0]['points'] = 90;

    $this->actingAs($this->office['admin'])->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('admin.settings.update', ['module' => 'leads', 'section' => 'scoring']), $values)->assertSessionHasNoErrors()->assertRedirect();

    expect(LeadScore::query()->sole())->score->toBe(90)->band->toBe('hot')->alerted_at->toBeNull()
        ->and(($this->told)())->toBe([]);
});

test('a refresh works through the deals in chunks', function () {
    ($this->useRules)(['values' => ['referral'], 'points' => 10]);
    $lead = ($this->lead)('referral');
    Queue::fake();

    (new RefreshLeadScores)->handle(app(ScoreLeads::class));

    expect(LeadScore::query()->sole()->deal_id)->toBe($lead->id);
    Queue::assertNotPushed(RefreshLeadScores::class);
});

test('settings that cannot work are refused', function (Closure $change, string $error) {
    $this->actingAs($this->office['admin'])
        ->put(route('admin.settings.update', ['module' => 'leads', 'section' => 'scoring']), $change(LeadScoringSettings::defaults()))
        ->assertSessionHasErrors($error);
})->with([
    'no band at 0' => [fn (array $values) => array_replace_recursive($values, ['bands' => [2 => ['min_score' => 5]]]), 'bands'],
    'two bands at one score' => [fn (array $values) => array_replace_recursive($values, ['bands' => [1 => ['min_score' => 60]]]), 'bands.0.min_score'],
    'an unknown channel' => [fn (array $values) => array_replace_recursive($values, ['rules' => [0 => ['values' => ['pigeon']]]]), 'rules.0'],
    'an unknown field' => [fn (array $values) => [...$values, 'rules' => [['kind' => 'field', 'field' => 'pigeon', 'values' => ['x'], 'at_least' => null, 'points' => 5]]], 'rules.0'],
    'too many points' => [fn (array $values) => array_replace_recursive($values, ['rules' => [0 => ['points' => 101]]]), 'rules.0.points'],
]);

test('only those who manage settings change the scoring', function () {
    $this->actingAs($this->office['manager'])
        ->put(route('admin.settings.update', ['module' => 'leads', 'section' => 'scoring']), LeadScoringSettings::defaults())
        ->assertForbidden();
});

test('the deals list can be filtered by band and sorted by score', function () {
    [$cold, $hot, $none] = [($this->lead)(), ($this->lead)(), ($this->lead)()];
    LeadScore::factory()->create(['deal_id' => $cold->id, 'score' => 5]);
    LeadScore::factory()->create(['deal_id' => $hot->id, 'score' => 80, 'band' => 'hot']);
    $this->actingAs($this->office['manager']);
    $ids = fn (array $query): array => array_column($this->get(route('deals.index', $query))->assertOk()->inertiaProps('rows.data'), 'id');

    expect($ids(['filters' => [['filter' => 'leads.band', 'operator' => 'is_any_of', 'value' => ['hot']]]]))->toBe([$hot->id])
        ->and($ids(['sort' => '-leads.score']))->toBe([$hot->id, $cold->id, $none->id])
        ->and($ids(['sort' => 'leads.score']))->toBe([$cold->id, $hot->id, $none->id]);
});

test('the deal page shows the score and what gave the points', function () {
    $lead = ($this->lead)();
    LeadScore::factory()->create(['deal_id' => $lead->id, 'score' => 80, 'band' => 'hot', 'reasons' => [['label' => 'Referral', 'points' => 80]]]);

    $panels = $this->actingAs($this->office['agent'])->get(route('deals.show', $lead))->assertOk()->inertiaProps('panels');

    expect(collect($panels)->pluck('props')->contains(fn (array $props): bool => ($props['score'] ?? null) === 80))->toBeTrue();
});

test('the mobile service pack brings rules for urgency and quantity', function () {
    app(ApplyPack::class)->handle('mobile-service');
    app(Settings::class)->forget();
    $lead = ($this->lead)('paid_search');

    app(SaveCustomFieldValues::class)->handle($lead, ['urgency' => 'today', 'quantity' => 4], requiresAll: false);

    expect(LeadScore::query()->sole())->score->toBe(70)->band->toBe('hot');
});
