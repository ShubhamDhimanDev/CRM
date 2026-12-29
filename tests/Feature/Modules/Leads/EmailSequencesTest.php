<?php

use App\Modules\Activities\Models\Activity;
use App\Modules\Automation\Enums\ScheduledActionStatus;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\ScheduledAction;
use App\Modules\Communications\Actions\EmailTimeline;
use App\Modules\Communications\Actions\OptOutOfMarketing;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Leads\Actions\SetEmailSequenceActive;
use App\Modules\Leads\Models\EmailSequence;
use App\Modules\Leads\Models\EmailSequenceEmail;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Pipelines\Actions\CreateDeal;
use App\Modules\Pipelines\Actions\MarkDealWon;
use App\Modules\Pipelines\Actions\MoveDealToStage;
use App\Modules\Pipelines\Data\DealData;
use App\Modules\Pipelines\Events\DealCreated;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['timezone' => 'Australia/Sydney', 'locale' => 'en_AU', 'currency' => 'AUD']);
    // 15:00 in Sydney.
    $this->travelTo(CarbonImmutable::parse('2027-02-01T04:00:00Z'));

    $this->pipeline = Pipeline::factory()->default()->withStages()->create();
    [$this->first, $this->second] = $this->pipeline->stages()->where('type', 'open')->orderBy('position')->get()->all();
    $this->contact = Contact::factory()->create(['first_name' => 'Ada', 'email' => 'ada@example.com', 'email_normalized' => 'ada@example.com']);
    $this->deal = Deal::factory()->for($this->pipeline)->for($this->contact)->create(['stage_id' => $this->first->id, 'title' => 'New tyres']);
    $this->admin = staffMember(DefaultRole::Admin);
    $this->actingAs($this->admin);

    $this->form = fn (array $changes = []): array => [
        'name' => 'Follow up quotes', 'stage_id' => $this->second->id, 'stops_on_reply' => true,
        'emails' => [
            ['id' => null, 'wait_value' => 5, 'wait_unit' => 'days', 'send_at' => '09:00', 'subject' => 'Still thinking?', 'body' => 'Second email'],
            ['id' => null, 'wait_value' => 2, 'wait_unit' => 'days', 'send_at' => '09:00', 'subject' => 'About {{ deal.title }}', 'body' => 'Hi {{ contact.first_name | "there" }}'],
        ],
        ...$changes,
    ];
    $this->sequence = function (array $changes = []): EmailSequence {
        $this->post(route('leads.email-sequences.store'), ($this->form)($changes))->assertSessionHasNoErrors();

        return app(SetEmailSequenceActive::class)->handle($this->admin, EmailSequence::query()->latest('id')->firstOrFail(), true);
    };
    $this->move = fn (PipelineStage $stage): Deal => app(MoveDealToStage::class)->handle(null, $this->deal, $stage->id);
    $this->sweepAt = function (string $utc): void {
        $this->travelTo(CarbonImmutable::parse($utc));
        $this->artisan('automation:sweep')->assertSuccessful();
    };
    $this->sent = fn (): array => CustomerMessage::query()->where('status', MessageStatus::Sent)->orderBy('id')->pluck('subject')->all();
});

test('a deal that enters the stage gets the emails in the order of their waiting times', function () {
    ($this->sequence)();
    ($this->move)($this->second);

    ($this->sweepAt)('2027-02-02T21:59:00Z');
    expect(($this->sent)())->toBe([]);

    ($this->sweepAt)('2027-02-02T22:00:30Z');
    expect(($this->sent)())->toBe(['About New tyres'])
        ->and(CustomerMessage::query()->sole())->body->toContain('Hi Ada')->is_marketing->toBeTrue();

    ($this->sweepAt)('2027-02-05T22:00:30Z');
    ($this->sweepAt)('2027-02-20T22:00:30Z');
    expect(($this->sent)())->toBe(['About New tyres', 'Still thinking?']);
});

test('the rest is not sent once something changed', function (Closure $change) {
    ($this->sequence)();
    ($this->move)($this->second);
    ($this->sweepAt)('2027-02-02T22:00:30Z');

    $change->call($this);

    ($this->sweepAt)('2027-02-05T22:00:30Z');
    expect(($this->sent)())->toBe(['About New tyres']);
})->with([
    'another stage' => [fn () => ($this->move)($this->first)],
    'won' => [fn () => app(MarkDealWon::class)->handle(null, $this->deal->refresh(), '100.00')],
    'a reply' => [fn () => Activity::factory()->create(['contact_id' => $this->contact->id, 'type' => EmailTimeline::RECEIVED, 'occurred_at' => now()])],
    'unsubscribed' => [fn () => app(OptOutOfMarketing::class)->byUser($this->admin, $this->contact)],
    'switched off' => [fn () => app(SetEmailSequenceActive::class)->handle($this->admin, EmailSequence::query()->sole(), false)],
    'removed' => [fn () => $this->post(route('leads.email-sequences.remove', EmailSequence::query()->sole()))],
]);

test('a reply does not stop a sequence that goes on', function () {
    ($this->sequence)(['stops_on_reply' => false]);
    ($this->move)($this->second);
    Activity::factory()->create(['contact_id' => $this->contact->id, 'type' => EmailTimeline::RECEIVED, 'occurred_at' => now()]);

    ($this->sweepAt)('2027-02-02T22:00:30Z');

    expect(($this->sent)())->toHaveCount(1);
});

test('a deal that comes back starts anew but gets no email twice', function () {
    ($this->sequence)();
    ($this->move)($this->second);
    ($this->sweepAt)('2027-02-02T22:00:30Z');
    ($this->move)($this->first);
    ($this->move)($this->second);

    ($this->sweepAt)('2027-02-05T22:00:30Z');
    expect(($this->sent)())->toBe(['About New tyres']);

    ($this->sweepAt)('2027-02-07T22:00:30Z');
    expect(($this->sent)())->toBe(['About New tyres', 'Still thinking?']);
});

test('only an enquiry or work starts the sequence of the first stage', function (?Closure $attribution, int $waiting) {
    ($this->sequence)(['stage_id' => $this->first->id]);
    $deal = Deal::factory()->for($this->pipeline)->for($this->contact)->create(['stage_id' => $this->first->id]);

    if ($attribution !== null) {
        LeadAttribution::factory()->create(['deal_id' => $deal->id, ...$attribution()]);
    }

    DealCreated::dispatch($deal->id);

    expect(ScheduledAction::query()->where('status', ScheduledActionStatus::Pending)->count())->toBe($waiting);
})->with([
    'an enquiry' => [fn (): array => [], 2],
    'by hand' => [null, 2],
    'a file' => [fn (): array => ['source_id' => LeadSource::factory()->import()->create()->id], 0],
    'an unfinished form' => [fn (): array => ['is_incomplete' => true], 0],
]);

test('a new deal in the stage starts it too', function () {
    ($this->sequence)(['stage_id' => $this->first->id]);

    app(CreateDeal::class)->handle(null, new DealData(contactId: $this->contact->id, title: 'Second deal', pipelineId: $this->pipeline->id));

    expect(ScheduledAction::query()->where('status', ScheduledActionStatus::Pending)->count())->toBe(2);
});

test('a changed text counts for emails that wait, and a removed email is left out', function () {
    $sequence = ($this->sequence)();
    ($this->move)($this->second);
    $first = $sequence->emails()->firstOrFail();

    $this->put(route('leads.email-sequences.update', $sequence), ($this->form)(['emails' => [
        ['id' => $first->id, 'wait_value' => 2, 'wait_unit' => 'days', 'send_at' => '09:00', 'subject' => 'New subject', 'body' => 'New text'],
    ]]))->assertSessionHasNoErrors();
    ($this->sweepAt)('2027-02-02T22:00:30Z');
    ($this->sweepAt)('2027-02-05T22:00:30Z');

    expect(($this->sent)())->toBe(['New subject'])
        ->and($sequence->refresh()->is_active)->toBeTrue()
        ->and(AuditLog::query()->where('event', EmailSequenceEmail::ALIAS.'.deleted')->count())->toBe(1);
});

test('a new sequence is off, and the pages show it', function () {
    $this->post(route('leads.email-sequences.store'), ($this->form)())->assertRedirect(route('leads.email-sequences.edit', EmailSequence::query()->sole()));
    $sequence = EmailSequence::query()->sole();

    expect($sequence->is_active)->toBeFalse()
        ->and(AutomationRule::query()->where('key', $sequence->ruleKey())->sole()->is_active)->toBeFalse();

    $this->get(route('leads.email-sequences.index'))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('leads/admin/email-sequences')->has('sequences', 1)->where('sequences.0.emails', 2)->where('sequences.0.isActive', false));
    $this->get(route('leads.email-sequences.create'))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('leads/admin/email-sequence')->where('sequence', null)->has('stages'));
    $this->get(route('leads.email-sequences.edit', $sequence))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('sequence.emails.0.wait_value', 2)->where('sequence.emails.1.wait_value', 5)->where('preview.subject', 'About Example deal'));
});

test('a mistake is named at its email', function (array $changes, string $field) {
    $this->post(route('leads.email-sequences.store'), ($this->form)($changes))->assertSessionHasErrors($field);

    expect(EmailSequence::query()->count())->toBe(0)
        ->and(AutomationRule::query()->count())->toBe(0);
})->with([
    'no name' => [['name' => ' '], 'name'],
    'a stage that is gone' => [['stage_id' => 0], 'stage_id'],
    'no emails' => [['emails' => []], 'emails'],
    'an unknown field' => [['emails' => [['wait_value' => 1, 'wait_unit' => 'days', 'subject' => 'Hi', 'body' => '{{ invoice.number }}']]], 'emails.0.body'],
    'no subject' => [['emails' => [['wait_value' => 1, 'wait_unit' => 'days', 'subject' => '', 'body' => 'Hi']]], 'emails.0.subject'],
    'too long a wait' => [['emails' => [['wait_value' => 5000, 'wait_unit' => 'days', 'subject' => 'Hi', 'body' => 'Hi']]], 'emails.0.wait_value'],
]);

test('an email of another sequence cannot be taken', function () {
    $other = EmailSequenceEmail::factory()->create();
    $sequence = ($this->sequence)();

    $this->put(route('leads.email-sequences.update', $sequence), ($this->form)(['emails' => [
        ['id' => $other->id, 'wait_value' => 1, 'wait_unit' => 'days', 'subject' => 'Mine', 'body' => 'Mine'],
    ]]))->assertSessionHasErrors('emails');

    expect($other->refresh()->subject)->toBe('Any questions?')
        ->and($sequence->emails()->count())->toBe(2);
});

test('the preview shows an unsaved email with a deal', function () {
    $this->postJson(route('leads.email-sequences.preview'), ['subject' => 'About {{ deal.title }}', 'body' => 'Hi', 'record' => $this->deal->id])
        ->assertOk()->assertJsonPath('subject', 'About New tyres');
});

test('a sequence is changed on its own page only, not under the automation rules', function () {
    $sequence = ($this->sequence)();
    $rule = AutomationRule::query()->where('key', $sequence->ruleKey())->sole();

    $this->get(route('automation.rules.index'))->assertInertia(fn (AssertableInertia $page) => $page->has('rules', 0));
    $this->put(route('automation.rules.active', $rule), ['active' => false])->assertNotFound();

    expect($rule->refresh()->is_active)->toBeTrue();
});

test('only admins look after the sequences', function (DefaultRole $role) {
    $sequence = ($this->sequence)();
    $this->actingAs(staffMember($role));

    $this->get(route('leads.email-sequences.index'))->assertForbidden();
    $this->post(route('leads.email-sequences.store'), ($this->form)())->assertForbidden();
    $this->put(route('leads.email-sequences.active', $sequence), ['active' => false])->assertForbidden();
    $this->post(route('leads.email-sequences.preview'), ['subject' => 'Hi', 'body' => 'Hi'])->assertForbidden();
    $this->post(route('leads.email-sequences.remove', $sequence))->assertForbidden();
})->with([DefaultRole::Manager, DefaultRole::Agent]);
