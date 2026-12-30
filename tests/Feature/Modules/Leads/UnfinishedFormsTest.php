<?php

use App\Modules\Leads\Actions\TakeInUnfinishedForms;
use App\Modules\Leads\Automation\LeadSentByCustomer;
use App\Modules\Leads\Data\FormOptions;
use App\Modules\Leads\Enums\SubmissionStatus;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Data\Settings\RegionalSettings;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['locale' => 'en_AU', 'currency' => 'AUD']);
    Pipeline::factory()->default()->withStages()->create();
    $this->source = LeadSource::factory()->create(['options' => ['keep_unfinished' => true, 'consent_text' => 'You may call me.']]);
    $this->visit = str_repeat('ab', 16);
    $this->leave = fn (array $fields = [], array $headers = []) => $this->post(
        route('leads.capture.unfinished', $this->source->public_key),
        ['email' => 'ada@example.com', FormOptions::DRAFT_FIELD => $this->visit, FormOptions::CONSENT_FIELD => '1', ...$fields],
        $headers,
    )->assertNoContent();
    $this->finish = fn (array $fields = []) => $this->postJson(
        route('leads.capture.store', $this->source->public_key),
        ['name' => 'Ada', 'email' => 'ada@example.com', FormOptions::DRAFT_FIELD => $this->visit, ...$fields],
    )->assertAccepted();
    $this->wait = function (int $minutes = 31): void {
        $this->travel($minutes)->minutes();
        $this->artisan('leads:unfinished')->assertSuccessful();
    };
});

test('a form left unfinished becomes an incomplete lead after a while', function () {
    ($this->leave)(['message' => 'Two tyres', 'card_number' => '4111', 'landing_page' => 'https://shop.example/?utm_campaign=Spring']);

    $draft = LeadSubmission::query()->sole();
    expect($draft->status)->toBe(SubmissionStatus::Draft)
        ->and($draft->consent_text)->toBe('You may call me.')
        ->and(array_keys($draft->payload))->toEqualCanonicalizing(['email', 'message', 'landing_page']);

    ($this->wait)(TakeInUnfinishedForms::WAIT_MINUTES - 1);
    expect(Deal::query()->count())->toBe(0);

    ($this->wait)(2);
    expect($draft->refresh()->status)->toBe(SubmissionStatus::Created)
        ->and($draft->deal?->contact->email)->toBe('ada@example.com')
        ->and(LeadAttribution::query()->sole())->is_incomplete->toBeTrue()->utm_campaign->toBe('Spring');
});

test('nothing is kept without a yes, a way to reach the visitor or a form that asks', function (array $fields, array $options = [], array $headers = []) {
    $this->source->update(['options' => ['keep_unfinished' => true, ...$options]]);

    ($this->leave)($fields, $headers);

    expect(LeadSubmission::query()->count())->toBe(0);
})->with([
    'no yes' => [[FormOptions::CONSENT_FIELD => null]],
    'a no' => [[FormOptions::CONSENT_FIELD => '0']],
    'no visit' => [[FormOptions::DRAFT_FIELD => 'x']],
    'no email or phone' => [['email' => null, 'name' => 'Ada']],
    'a broken email' => [['email' => 'ada@']],
    'a phone number half typed' => [['email' => null, 'phone' => '041']],
    'a bot' => [[FormOptions::DEFAULT_HONEYPOT => 'x']],
    'a form that does not ask' => [[], ['keep_unfinished' => false]],
    'a form with a captcha' => [[], ['captcha' => true]],
    'another website' => [[], ['allowed_origins' => ['https://shop.example']], ['Origin' => 'https://evil.example']],
]);

test('an unknown or switched-off form answers the same and keeps nothing', function () {
    $this->source->update(['is_active' => false]);
    ($this->leave)();
    $this->post(route('leads.capture.unfinished', 'nope'), ['email' => 'ada@example.com'])->assertNoContent();

    expect(LeadSubmission::query()->count())->toBe(0);
});

test('typing on replaces what was kept, and sending the form too', function () {
    ($this->leave)();
    ($this->leave)(['message' => 'Two tyres']);
    expect(LeadSubmission::query()->sole()->payload)->toBe(['email' => 'ada@example.com', 'message' => 'Two tyres']);

    ($this->finish)();
    ($this->wait)();

    expect(LeadSubmission::query()->sole())->status->toBe(SubmissionStatus::Created)->is_incomplete->toBeFalse()
        ->and(LeadSubmission::query()->sole()->payload)->not->toHaveKey(FormOptions::DRAFT_FIELD)
        ->and(LeadAttribution::query()->sole()->is_incomplete)->toBeFalse();
});

test('taking the yes away deletes what was kept', function () {
    ($this->leave)();
    ($this->leave)([FormOptions::CONSENT_FIELD => '0']);

    expect(LeadSubmission::query()->count())->toBe(0);
});

test('drafts are deleted when the form stops keeping them', function () {
    ($this->leave)();
    $this->source->update(['options' => ['keep_unfinished' => false]]);

    ($this->wait)();

    expect(LeadSubmission::query()->count())->toBe(0)->and(Deal::query()->count())->toBe(0);
});

test('an incomplete lead is complete once the customer sends the form', function () {
    ($this->leave)();
    ($this->wait)();
    expect(LeadAttribution::query()->sole()->is_incomplete)->toBeTrue();

    ($this->finish)();

    expect(Deal::query()->count())->toBe(1)
        ->and(LeadAttribution::query()->sole()->is_incomplete)->toBeFalse();
});

test('an unfinished form after a sent one leaves the lead complete', function () {
    ($this->finish)([FormOptions::DRAFT_FIELD => null]);
    ($this->leave)();
    ($this->wait)();

    expect(Deal::query()->count())->toBe(1)
        ->and(LeadAttribution::query()->sole()->is_incomplete)->toBeFalse();
});

test('an incomplete lead gets no acknowledgement', function () {
    ($this->leave)();
    ($this->wait)();
    $condition = app(LeadSentByCustomer::class);

    expect($condition->passes(Deal::query()->sole(), [], []))->toBeFalse();

    ($this->finish)();
    expect($condition->passes(Deal::query()->sole(), [], []))->toBeTrue();
});

test('the embedded form asks only when the form keeps unfinished ones', function () {
    $script = fn (): string => (string) $this->get(route('leads.capture.embed', $this->source->public_key))->assertOk()->getContent();
    expect($script())->toContain('You may call me.');

    $this->source->update(['options' => []]);
    expect($script())->not->toContain('You may call me.')->toContain('"unfinished":null');
});

test('a form cannot both keep unfinished forms and use a captcha', function () {
    $office = salesOffice();
    $values = fn (array $changes): array => [
        'name' => 'Quote form', 'pipeline_id' => null, 'fields' => [['name' => 'email', 'target' => 'contact.email', 'label' => null, 'required' => true]],
        'default_tags' => [], 'captcha' => false, 'keep_unfinished' => true, 'consent_text' => 'Keep it.', 'finder' => false, 'finder_fields' => [], 'finder_prices' => false, ...$changes,
    ];
    $this->actingAs($office['admin']);

    $this->put(route('leads.sources.update', $this->source), $values(['captcha' => true]))->assertSessionHasErrors();
    $this->put(route('leads.sources.update', $this->source), $values([]))->assertSessionHasNoErrors();

    $options = FormOptions::of($this->source->refresh());
    expect($options->keepsUnfinished)->toBeTrue()->and($options->consentText)->toBe('Keep it.');
});
