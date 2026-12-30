<?php

use App\Modules\Communications\Actions\OptOutOfMarketing;
use App\Modules\Communications\Enums\CampaignStatus;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Models\ConsentRecord;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\EmailCampaign;
use App\Modules\Communications\Queries\MarketingConsent;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Leads\Data\FieldTargets;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\DefaultRole;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Modules\Communications\Fixtures\FakeSmsService;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['timezone' => 'Australia/Melbourne', 'locale' => 'en_AU', 'currency' => 'AUD']);
    storeSettings(BrandSettings::class, ['display_name' => 'Tyre Shop']);
    storeSettings(BusinessSettings::class, ['phone' => '+61 3 5550 0100']);
    // 15:00 in Melbourne.
    $this->travelTo(CarbonImmutable::parse('2027-02-01T04:00:00Z'));
    $this->admin = staffMember(DefaultRole::Admin);
    $this->actingAs($this->admin);
    $this->sms = FakeSmsService::register();

    $this->customer = function (string $phone, bool $isAgreed = true): Contact {
        $contact = Contact::factory()->create(['first_name' => 'Ada', 'phone' => $phone, 'phone_e164' => $phone]);

        if ($isAgreed) {
            ConsentRecord::factory()->for($contact)->forSms()->create();
        }

        return $contact;
    };
    $this->campaign = function (): EmailCampaign {
        $this->post(route('communications.campaigns.store'), ['channel' => 'sms', 'name' => 'Winter', 'body' => 'Hi {{ contact.first_name | "there" }}, 10% off', 'filters' => []])->assertSessionHasNoErrors();

        return EmailCampaign::query()->latest('id')->firstOrFail();
    };
    $this->send = fn (EmailCampaign $campaign) => $this->post(route('communications.campaigns.send', $campaign), ['scheduled_at' => null]);
    $this->minute = fn () => $this->artisan('communications:send-campaigns')->assertSuccessful();
    $this->agreed = fn (Contact $contact, ChannelType $channel): bool => app(MarketingConsent::class)->constrain(Contact::query()->whereKey($contact->id), channel: $channel)->exists();
});

test('an SMS campaign goes to those who agreed to SMS and says how to opt out', function () {
    ($this->customer)('+61412345671');
    ($this->customer)('+61412345672', isAgreed: false);
    $emailOnly = ($this->customer)('+61412345673', isAgreed: false);
    ConsentRecord::factory()->for($emailOnly)->create();

    ($this->send)(($this->campaign)())->assertSessionHasNoErrors();
    ($this->minute)();

    expect($this->sms->sent)->toHaveCount(1)
        ->and($this->sms->sent[0]->to)->toBe('+61412345671')
        ->and($this->sms->sent[0]->text)->toStartWith('Hi Ada, 10% off')->toContain('Tyre Shop. Reply STOP to opt out');
});

test('a sender that takes no replies gets a link to opt out instead', function () {
    $this->sms->acceptsReplies = false;
    $contact = ($this->customer)('+61412345671');

    ($this->send)(($this->campaign)());
    ($this->minute)();

    $token = CustomerMessage::query()->sole()->link_token;
    expect($this->sms->sent[0]->text)->toContain((string) $token)->not->toContain('STOP');

    $this->post(route('communications.unsubscribe.store', $token));
    expect(($this->agreed)($contact, ChannelType::Sms))->toBeFalse();
});

test('SMS campaigns wait for the day', function (string $time, int $sent) {
    ($this->customer)('+61412345671');
    ($this->send)(($this->campaign)());

    $this->travelTo(CarbonImmutable::parse("2027-02-02 {$time}", 'Australia/Melbourne'));
    ($this->minute)();

    expect($this->sms->sent)->toHaveCount($sent);
})->with(['too early' => ['08:59', 0], 'morning' => ['09:00', 1], 'evening' => ['19:59', 1], 'too late' => ['20:00', 0]]);

test('a campaign is not sent without a service, and pauses when it goes away', function () {
    ($this->customer)('+61412345671');
    $campaign = ($this->campaign)();
    ($this->send)($campaign)->assertSessionHasNoErrors();
    $this->sms->isAvailable = false;

    ($this->minute)();
    expect($campaign->refresh()->status)->toBe(CampaignStatus::Paused);

    $second = ($this->campaign)();
    ($this->send)($second)->assertSessionHasErrors();
    expect($second->refresh()->status)->toBe(CampaignStatus::Draft);
    $this->get(route('communications.campaigns.index'))->assertInertia(fn (AssertableInertia $page) => $page->where('canSendSms', false));
});

test('a customer who opted out after the campaign began gets nothing', function () {
    $contact = ($this->customer)('+61412345671');
    ($this->send)(($this->campaign)());
    app(OptOutOfMarketing::class)->byText($contact, '+61412345671');

    ($this->minute)();

    expect($this->sms->sent)->toBe([])
        ->and(CustomerMessage::query()->where('status', MessageStatus::Sent)->count())->toBe(0);
});

test('a test SMS goes to the phone of the user and needs one', function () {
    $campaign = ($this->campaign)();
    $this->post(route('communications.campaigns.test', $campaign))->assertSessionHasErrors();

    $this->admin->update(['phone' => '+61400000009']);
    $this->post(route('communications.campaigns.test', $campaign))->assertSessionHasNoErrors();

    expect(array_column($this->sms->sent, 'to'))->toBe(['+61400000009']);
});

test('a consent to SMS is noted and removed apart from the one to emails', function () {
    $contact = Contact::factory()->create(['phone' => '0412 345 671', 'phone_e164' => '+61412345671', 'email' => 'ada@example.com', 'email_normalized' => 'ada@example.com']);

    $this->post(route('communications.contacts.consent.store', $contact), ['channel' => 'sms', 'wording' => 'Asked on the phone'])->assertSessionHasNoErrors();
    expect(($this->agreed)($contact, ChannelType::Sms))->toBeTrue()
        ->and(($this->agreed)($contact, ChannelType::Email))->toBeFalse();

    $this->delete(route('communications.contacts.consent.destroy', $contact), ['channel' => 'sms'])->assertSessionHasNoErrors();
    expect(($this->agreed)($contact, ChannelType::Sms))->toBeFalse();
});

test('a consent to SMS ends with the number it was given for', function () {
    $contact = ($this->customer)('+61412345671');

    $contact->update(['phone' => '+61412345999', 'phone_e164' => '+61412345999']);

    expect(($this->agreed)($contact, ChannelType::Sms))->toBeFalse();
});

test('a tick for SMS in a website form is a consent to SMS only', function () {
    Pipeline::factory()->default()->withStages()->create();
    $source = LeadSource::factory()->create([
        'field_map' => ['email' => 'contact.email', 'phone' => 'contact.phone', 'news' => FieldTargets::SMS_CONSENT],
        'options' => ['fields' => [['name' => 'news', 'label' => 'Text me offers']]],
    ]);

    $this->postJson(route('leads.capture.store', $source->public_key), ['email' => 'bea@example.com', 'phone' => '0412 345 671', 'news' => '1'])->assertAccepted();

    $bea = Contact::query()->where('email_normalized', 'bea@example.com')->sole();
    expect(($this->agreed)($bea, ChannelType::Sms))->toBeTrue()
        ->and(($this->agreed)($bea, ChannelType::Email))->toBeFalse();
});
