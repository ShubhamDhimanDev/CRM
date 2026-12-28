<?php

use App\Modules\Activities\Models\Activity;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Leads\Actions\EscalateLead;
use App\Modules\Leads\Data\Settings\LeadEscalationSettings;
use App\Modules\Leads\Models\AssignmentRule;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Illuminate\Notifications\DatabaseNotification;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['locale' => 'en_AU', 'currency' => 'AUD']);
    $this->office = salesOffice();
    $this->pipeline = Pipeline::factory()->default()->withStages()->create();
    LeadSource::factory()->manual()->create();
});

test('only an admin opens and changes the lead settings', function (string $role) {
    $source = LeadSource::factory()->create();
    $key = $source->public_key;
    $this->actingAs($this->office[$role]);

    foreach (['leads.sources.index', 'leads.submissions.index', 'leads.channel-rules.index', 'leads.service-areas.index', 'leads.assignment-rules.index'] as $route) {
        $this->get(route($route))->assertForbidden();
    }

    $this->get(route('leads.sources.edit', $source))->assertForbidden();
    $this->post(route('leads.sources.key', $source))->assertForbidden();
    $this->put(route('leads.sources.active', $source), ['is_active' => false])->assertForbidden();
    $this->put(route('leads.assignment-rules.defaults'), ['default_owner_id' => $this->office[$role]->id])->assertForbidden();

    expect($source->refresh()->public_key)->toBe($key)->and($source->is_active)->toBeTrue();
})->with(['manager', 'agent', 'accounts', 'technician']);

test('an admin opens the lead settings', function () {
    $this->actingAs($this->office['admin']);

    foreach (['leads.sources.index', 'leads.submissions.index', 'leads.channel-rules.index', 'leads.service-areas.index', 'leads.assignment-rules.index'] as $route) {
        $this->get(route($route))->assertOk();
    }
});

test('only roles that create deals add a lead by hand', function (string $role, bool $mayAdd) {
    $response = $this->actingAs($this->office[$role])->post(route('leads.deals.store'), ['first_name' => 'Ada', 'email' => 'ada@example.com', 'title' => 'New fence']);

    $mayAdd ? $response->assertSessionHasNoErrors()->assertRedirect(route('deals.show', Deal::query()->sole())) : $response->assertForbidden();
    expect(Deal::query()->count())->toBe($mayAdd ? 1 : 0);

    if ($mayAdd) {
        expect(Deal::query()->sole()->owner_id)->toBe($this->office[$role]->id);
    }
})->with([['admin', true], ['manager', true], ['agent', true], ['accounts', false], ['technician', false]]);

test('a lead by hand cannot name a contact the user does not see', function () {
    $contact = Contact::factory()->ownedBy($this->office['outsider'], $this->office['service'])->create();

    $this->actingAs($this->office['agent'])->post(route('leads.deals.store'), ['contact_id' => $contact->id, 'title' => 'Fence'])->assertSessionHasErrors('contact_id');

    expect(Deal::query()->count())->toBe(0);
});

test('typing the details of a colleague\'s customer joins their deal without showing it', function () {
    $contact = Contact::factory()->ownedBy($this->office['colleague'], $this->office['sales'])->create(['email' => 'ada@example.com', 'email_normalized' => 'ada@example.com']);
    $deal = Deal::factory()->for($this->pipeline)->for($contact)->ownedBy($this->office['colleague'], $this->office['sales'])->create();

    $this->actingAs($this->office['agent'])->post(route('leads.deals.store'), ['first_name' => 'Ada', 'email' => 'ada@example.com', 'message' => 'Called again'])
        ->assertSessionHasNoErrors()->assertRedirect(route('deals.index'));

    expect(Deal::query()->count())->toBe(1)
        ->and($deal->refresh()->owner_id)->toBe($this->office['colleague']->id);
    $this->get(route('deals.show', $deal))->assertForbidden();
});

test('a lead given out by the rules is not shown to an agent who may not see it', function () {
    AssignmentRule::factory()->fixed($this->office['colleague'])->create();

    $this->actingAs($this->office['agent'])->post(route('leads.deals.store'), ['first_name' => 'Ada', 'apply_assignment_rules' => true])->assertRedirect(route('deals.index'));

    expect(Deal::query()->sole()->owner_id)->toBe($this->office['colleague']->id);
});

test('the new owner of a lead is told, unless they added it themselves', function () {
    AssignmentRule::factory()->fixed($this->office['colleague'])->create();
    $told = fn (string $user): int => DatabaseNotification::query()->where('notifiable_id', $this->office[$user]->id)->count();

    $this->actingAs($this->office['colleague'])->post(route('leads.deals.store'), ['first_name' => 'Ada'])->assertSessionHasNoErrors();
    expect($told('colleague'))->toBe(0);

    $this->actingAs($this->office['agent'])->post(route('leads.deals.store'), ['first_name' => 'Bea', 'apply_assignment_rules' => true])->assertSessionHasNoErrors();
    expect($told('colleague'))->toBe(1)->and($told('agent'))->toBe(0);
});

test('a late lead is escalated once to the managers of its team', function () {
    $lead = Deal::factory()->for($this->pipeline)->ownedBy($this->office['agent'], $this->office['sales'])->create();
    LeadAttribution::factory()->create(['deal_id' => $lead->id]);

    app(EscalateLead::class)->handle($lead);
    app(EscalateLead::class)->handle($lead);

    expect(Activity::query()->where('type', EscalateLead::TYPE)->count())->toBe(1)
        ->and(DatabaseNotification::query()->pluck('notifiable_id')->all())->toBe([$this->office['manager']->id])
        ->and($lead->refresh()->owner_id)->toBe($this->office['agent']->id);
});

test('a contacted, closed or own lead is not escalated', function (Closure $change) {
    $lead = Deal::factory()->for($this->pipeline)->ownedBy($this->office['agent'], $this->office['sales'])->create();
    LeadAttribution::factory()->create(['deal_id' => $lead->id]);
    $change->call($this, $lead);

    app(EscalateLead::class)->handle($lead);

    expect(DatabaseNotification::query()->count())->toBe(0);
})->with([
    'contacted' => [fn (Deal $deal) => $deal->forceFill(['first_contacted_at' => now()])->save()],
    'lost' => [fn (Deal $deal) => $deal->forceFill(['status' => 'lost'])->save()],
    'added by its owner' => [fn (Deal $deal) => $deal->forceFill(['created_by' => $deal->owner_id])->save()],
    'switched off' => [fn (Deal $deal) => storeSettings(LeadEscalationSettings::class, ['enabled' => false])],
]);

test('a late lead can be passed on to the next person', function () {
    storeSettings(LeadEscalationSettings::class, ['reassign' => true]);
    AssignmentRule::factory()->rotating([$this->office['agent'], $this->office['colleague']])->create();
    $lead = Deal::factory()->for($this->pipeline)->ownedBy($this->office['agent'], $this->office['sales'])->create();
    LeadAttribution::factory()->create(['deal_id' => $lead->id]);

    app(EscalateLead::class)->handle($lead);

    expect($lead->refresh()->owner_id)->toBe($this->office['colleague']->id)
        ->and(DatabaseNotification::query()->pluck('notifiable_id')->sort()->values()->all())->toBe([$this->office['manager']->id, $this->office['colleague']->id]);
});
