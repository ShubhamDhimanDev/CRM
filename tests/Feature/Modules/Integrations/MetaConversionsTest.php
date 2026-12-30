<?php

use App\Modules\Contacts\Models\Contact;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Leads\Actions\CaptureLead;
use App\Modules\Leads\Actions\RegisterAdForm;
use App\Modules\Leads\Data\AttributionData;
use App\Modules\Leads\Data\LeadData;
use App\Modules\Leads\Data\Settings\ConversionSettings;
use App\Modules\Leads\Enums\AdConversionEvent;
use App\Modules\Leads\Enums\AdConversionStatus;
use App\Modules\Leads\Enums\SubmissionStatus;
use App\Modules\Leads\Jobs\SendAdConversion;
use App\Modules\Leads\Models\AdConversionRecord;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Pipelines\Actions\MarkDealWon;
use App\Modules\Pipelines\Actions\MoveDealToStage;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

/*
| Conversion events to Meta (#10, DES-0036): off until somebody switches them
| on, only for leads from Meta's ads, each once. Nothing is sent to Meta.
*/

beforeEach(function () {
    MoneyFixtures::business();
    Http::preventStrayRequests();
    Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);
    $this->pipeline = Pipeline::factory()->default()->withStages()->create();
    $this->qualified = PipelineStage::factory()->create(['pipeline_id' => $this->pipeline->id, 'position' => 50]);
    $this->contact = Contact::factory()->create(['email' => 'Ada@Example.com', 'phone' => '0412345678', 'phone_e164' => '+61412345678']);
    $this->switchOn = fn () => storeSettings(ConversionSettings::class, ['enabled' => true, 'qualified_stage_ids' => [$this->qualified->id]]);
    $this->connect = fn (array $settings = []) => IntegrationConnection::factory()->forProvider('meta_conversions')->withCredentials(['access_token' => 'token-2'])->create(['settings' => ['dataset_id' => '555', ...$settings]]);
    $this->capture = fn (array $clickIds = [], ?LeadSource $source = null, ?string $externalId = null): Deal => app(CaptureLead::class)->handle(
        new LeadSubmission(['source_id' => ($source ?? LeadSource::factory()->create())->id, 'external_id' => $externalId, 'status' => SubmissionStatus::Pending, 'payload' => [], 'received_at' => now()]),
        new LeadData(contactId: $this->contact->id, attribution: new AttributionData(clickIds: $clickIds)),
    )->deal;
    $this->metaForm = fn (): LeadSource => LeadSource::factory()->adPlatform()->create(['key' => 'meta_1', 'options' => [RegisterAdForm::OPTION => ['platform' => 'meta', 'id' => '1']]]);
});

/**
 * @return list<array<string, mixed>>
 */
function sentConversions(): array
{
    return Http::recorded()->map(fn (array $exchange): array => $exchange[0]['data'][0])->values()->all();
}

it('sends nothing while the switch is off, which it is at first', function () {
    ($this->connect)();

    $deal = ($this->capture)(source: ($this->metaForm)(), externalId: '123456789012345');
    app(MarkDealWon::class)->handle(null, $deal, '100.00');

    Http::assertNothingSent();
    expect(AdConversionRecord::query()->count())->toBe(0);
});

it('sends nothing without a connection', function () {
    ($this->switchOn)();

    ($this->capture)(['fbclid' => 'click-1']);

    Http::assertNothingSent();
});

it('tells Meta of a lead, a qualified one and a sale, each once, with hashed details', function () {
    ($this->connect)();
    ($this->switchOn)();
    $first = $this->pipeline->stages()->orderBy('position')->first();

    $deal = ($this->capture)(source: ($this->metaForm)(), externalId: '123456789012345');
    app(MoveDealToStage::class)->handle(null, $deal, $this->qualified->id);
    app(MoveDealToStage::class)->handle(null, $deal->refresh(), $first->id);
    app(MoveDealToStage::class)->handle(null, $deal->refresh(), $this->qualified->id);
    app(MarkDealWon::class)->handle(null, $deal->refresh(), '1250.50');

    $sent = sentConversions();
    expect(array_column($sent, 'event_name'))->toBe(['Lead', 'QualifiedLead', 'Purchase'])
        ->and($sent[0]['action_source'])->toBe('system_generated')
        ->and($sent[0]['user_data'])->toBe([
            'lead_id' => '123456789012345',
            'em' => [hash('sha256', 'ada@example.com')],
            'ph' => [hash('sha256', '61412345678')],
        ])
        ->and($sent[0]['custom_data'])->not->toHaveKey('value')
        ->and($sent[2]['custom_data'])->toMatchArray(['value' => 1250.5, 'currency' => 'AUD'])
        ->and(AdConversionRecord::query()->pluck('status')->unique()->all())->toBe([AdConversionStatus::Sent]);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://graph.facebook.com/v27.0/555/events' && $request->hasHeader('Authorization', 'Bearer token-2'));
    // Nothing that can be read.
    expect(json_encode($sent))->not->toContain('xample.com')->not->toContain('412345678"')->not->toContain($this->contact->first_name);
});

it('says nothing about customers who did not come from an ad of Meta', function (array $clickIds) {
    ($this->connect)();
    ($this->switchOn)();

    ($this->capture)($clickIds);

    Http::assertNothingSent();
})->with(['a visitor of the website' => [[]], 'a Google ad' => [['gclid' => 'g-1']], 'a WhatsApp ad while WhatsApp is not connected' => [['ctwa_clid' => 'w-1']]]);

it('names the click for a visitor from an ad', function () {
    $this->freezeSecond();
    ($this->connect)(['test_event_code' => 'TEST1']);
    ($this->switchOn)();

    ($this->capture)(['fbclid' => 'click-1']);

    expect(sentConversions()[0]['user_data']['fbc'])->toBe('fb.1.'.now()->getTimestampMs().'.click-1');
    Http::assertSent(fn (Request $request): bool => $request['test_event_code'] === 'TEST1');
});

it('sends only the click for a WhatsApp ad, to the dataset of WhatsApp', function () {
    IntegrationConnection::factory()->forProvider('whatsapp')->withCredentials(['access_token' => 't', 'app_secret' => 's', 'webhook_verify_token' => 'v'])->create(['settings' => ['phone_number_id' => '1', 'business_account_id' => '1022']]);
    ($this->connect)(['whatsapp_dataset_id' => '777']);
    ($this->switchOn)();

    ($this->capture)(['ctwa_clid' => 'w-1']);

    expect(sentConversions()[0])->event_name->toBe('LeadSubmitted')->action_source->toBe('business_messaging')
        ->user_data->toBe(['whatsapp_business_account_id' => '1022', 'ctwa_clid' => 'w-1']);
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/777/events'));
});

it('leaves out what was waiting when the switch is turned off or the contact erased', function (Closure $change) {
    ($this->connect)();
    $deal = ($this->capture)(['fbclid' => 'click-1']);
    storeSettings(ConversionSettings::class, ['enabled' => true, 'qualified_stage_ids' => []]);
    $record = AdConversionRecord::query()->create(['deal_id' => $deal->id, 'platform' => 'meta_conversions', 'event' => AdConversionEvent::Lead, 'status' => AdConversionStatus::Queued, 'occurred_at' => now()]);
    $change->call($this);

    SendAdConversion::dispatchSync($record->id);

    Http::assertNothingSent();
    expect($record->refresh()->status)->toBe(AdConversionStatus::Skipped);
})->with([
    'switched off' => [fn () => $this->actingAs(MoneyFixtures::user(DefaultRole::Admin))->put(route('admin.settings.update', ['module' => 'leads', 'section' => 'conversions']), ['enabled' => false])->assertSessionHasNoErrors()],
    'erased' => [fn () => $this->contact->forceFill(['erased_at' => now()])->save()],
]);

it('says why Meta did not take an event', function () {
    Http::swap(new Factory);
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['code' => 100, 'message' => 'secret detail']], 400)]);
    ($this->connect)();
    ($this->switchOn)();

    ($this->capture)(['fbclid' => 'click-1']);

    expect(AdConversionRecord::query()->sole())->status->toBe(AdConversionStatus::Failed)->error->toContain('dataset')->not->toContain('secret detail');
});

it('lets only an administrator decide', function () {
    $address = route('admin.settings.edit', ['module' => 'leads', 'section' => 'conversions']);

    $this->actingAs(MoneyFixtures::user(DefaultRole::Manager))->get($address)->assertForbidden();
    $this->actingAs(MoneyFixtures::user(DefaultRole::Admin))->get($address)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('leads/admin/settings/conversions')
        ->where('values.enabled', false)
        ->where('overview.platforms', []));
});
