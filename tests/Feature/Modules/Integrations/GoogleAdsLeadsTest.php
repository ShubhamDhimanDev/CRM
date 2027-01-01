<?php

use App\Modules\Contacts\Models\Contact;
use App\Modules\Integrations\Enums\WebhookStatus;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Models\WebhookCall;
use App\Modules\Leads\Actions\TakeInRefusedLeads;
use App\Modules\Leads\Models\ChannelRule;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

/*
| Lead forms of Google Ads (#15, DES-0042), in the shape of Google's own
| samples. Google is never called.
*/

beforeEach(function () {
    MoneyFixtures::business();
    Http::preventStrayRequests();
    Pipeline::factory()->default()->withStages()->create();
    IntegrationConnection::factory()->forProvider('google_ads')->withCredentials(['webhook_key' => 'our-key'])->create();
});

/**
 * @param  array<string, mixed>  $lead
 */
function googleSends(array $lead = []): TestResponse
{
    return test()->postJson(route('integrations.webhooks.store', 'google_ads'), [
        'lead_id' => 'Cj0KCQjw-1',
        'campaign_id' => 123456,
        'gcl_id' => 'click-1',
        'user_column_data' => [
            ['column_name' => 'Full Name', 'string_value' => 'Ada Lovelace', 'column_id' => 'FULL_NAME'],
            ['column_name' => 'User Phone', 'string_value' => '+61412345678', 'column_id' => 'PHONE_NUMBER'],
            ['column_name' => 'Postal Code', 'string_value' => '3000', 'column_id' => 'POSTAL_CODE'],
            ['string_value' => 'Four', 'column_id' => 'How many tyres?'],
        ],
        'api_version' => '1.0',
        'form_id' => 1234,
        'google_key' => 'our-key',
        ...$lead,
    ]);
}

function switchOnGoogleForm(): LeadSource
{
    $source = LeadSource::query()->where('key', 'google_ads_1234')->sole();
    $source->update(['is_active' => true]);

    return $source;
}

it('makes the form known with a test, without making a lead of it', function () {
    googleSends(['is_test' => true])->assertOk()->assertExactJson([]);

    expect(LeadSource::query()->where('key', 'google_ads_1234')->sole())
        ->is_active->toBeFalse()
        ->name->toBe('Google Ads: form 1234')
        ->field_map->toBe([
            'FULL_NAME' => 'contact.first_name',
            'PHONE_NUMBER' => 'contact.phone',
            'POSTAL_CODE' => 'contact.postcode',
            'How many tyres?' => 'message',
        ])
        ->and(LeadSubmission::query()->count())->toBe(0);
});

it('makes one lead of a lead that is delivered twice, and counts it as a search ad', function () {
    ChannelRule::factory()->create(['conditions' => ['click_ids' => ['gclid']], 'channel' => 'paid_search']);
    googleSends(['is_test' => true]);
    switchOnGoogleForm();

    googleSends()->assertOk();
    googleSends()->assertOk();

    expect(Deal::query()->count())->toBe(1)
        ->and(Contact::query()->sole())->first_name->toBe('Ada Lovelace')->phone_e164->toBe('+61412345678')->postcode->toBe('3000')
        ->and(LeadAttribution::query()->sole())
        ->channel->toBe('paid_search')
        ->click_ids->toBe(['gclid' => 'click-1'])
        ->campaign_id->toBe('123456')
        ->form_external_id->toBe('1234')
        ->and(LeadSubmission::query()->sole()->payload['How many tyres?'])->toBe('Four');
});

it('keeps the leads of a form that is still off, to take them in later', function () {
    googleSends();
    expect(Deal::query()->count())->toBe(0);

    app(TakeInRefusedLeads::class)->handle(switchOnGoogleForm());

    expect(Deal::query()->count())->toBe(1);
});

it('adds a question it had not seen, and leaves what was changed alone', function () {
    googleSends(['is_test' => true]);
    $source = switchOnGoogleForm();
    $source->update(['field_map' => [...$source->field_map, 'POSTAL_CODE' => 'message']]);

    googleSends(['user_column_data' => [
        ['string_value' => '3000', 'column_id' => 'POSTAL_CODE'],
        ['string_value' => 'ada@example.com', 'column_id' => 'EMAIL'],
    ]]);

    expect($source->refresh()->field_map)->toMatchArray(['POSTAL_CODE' => 'message', 'EMAIL' => 'contact.email', 'FULL_NAME' => 'contact.first_name'])
        ->and(Contact::query()->sole()->email)->toBe('ada@example.com');
});

it('refuses a lead without the right key, and never stores the key', function () {
    googleSends(['google_key' => 'guessed'])->assertUnauthorized();
    googleSends(['google_key' => null])->assertUnauthorized();
    expect(WebhookCall::query()->count())->toBe(0);

    googleSends();
    expect(WebhookCall::query()->sole()->payload)->not->toContain('our-key');
});

it('makes no source of a test of a form that is not saved at Google', function () {
    googleSends(['is_test' => true, 'form_id' => 123456789])->assertOk();

    expect(LeadSource::query()->where('type', 'ad_platform')->count())->toBe(0)
        ->and(WebhookCall::query()->sole()->status)->toBe(WebhookStatus::Ignored);
});

it('offers no fetching of forms, which Google does not list', function () {
    $this->actingAs(MoneyFixtures::user(DefaultRole::Admin))->get(route('leads.sources.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('adPlatforms', []));
});
