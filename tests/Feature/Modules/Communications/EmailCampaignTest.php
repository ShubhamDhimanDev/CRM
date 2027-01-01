<?php

use App\Models\User;
use App\Modules\Communications\Actions\OptOutOfMarketing;
use App\Modules\Communications\Data\Settings\FollowUpSettings;
use App\Modules\Communications\Enums\CampaignStatus;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Mail\CustomerEmail;
use App\Modules\Communications\Models\ConsentRecord;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\EmailCampaign;
use App\Modules\Communications\Models\MarketingOptOut;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Setting;
use App\Modules\Platform\Models\Tag;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['timezone' => 'Australia/Melbourne', 'locale' => 'en_AU', 'currency' => 'AUD']);
    storeSettings(BusinessSettings::class, ['phone' => '+61 3 5550 0100']);
    $this->travelTo(CarbonImmutable::parse('2027-02-01T04:00:00Z'));
    $this->admin = staffMember(DefaultRole::Admin);
    $this->actingAs($this->admin);

    $this->customer = function (string $email, bool $isAgreed = true, array $changes = []): Contact {
        $contact = Contact::factory()->create(['first_name' => ucfirst(strstr($email, '@', true)), 'email' => $email, 'email_normalized' => $email, ...$changes]);

        if ($isAgreed) {
            ConsentRecord::factory()->for($contact)->create();
        }

        return $contact;
    };
    $this->campaign = function (array $changes = []): EmailCampaign {
        $this->post(route('communications.campaigns.store'), [
            'name' => 'Winter', 'subject' => 'Offer for {{ contact.first_name | "you" }}', 'body' => 'Hi {{ contact.first_name | "there" }}', 'filters' => [], ...$changes,
        ])->assertSessionHasNoErrors();

        return EmailCampaign::query()->latest('id')->firstOrFail();
    };
    $this->send = fn (EmailCampaign $campaign, ?string $at = null) => $this->post(route('communications.campaigns.send', $campaign), ['scheduled_at' => $at]);
    $this->minute = function (int $count = 1): void {
        foreach (range(1, $count) as $ignored) {
            $this->artisan('communications:send-campaigns')->assertSuccessful();
            $this->travel(1)->minutes();
        }
    };
    $this->receivers = fn (): array => CustomerMessage::query()->where('status', MessageStatus::Sent)->orderBy('id')->pluck('to_address')->all();
});

test('a campaign goes once to everybody who agreed, and to nobody else', function () {
    ($this->customer)('ada@example.com');
    ($this->customer)('bea@example.com', isAgreed: false);
    ($this->customer)('cid@example.com');
    MarketingOptOut::factory()->for(($this->customer)('dan@example.com'))->create();
    ($this->customer)('ada@example.com');
    Contact::factory()->create(['email' => null, 'email_normalized' => null]);
    ($this->customer)('eve@example.com')->delete();
    $campaign = ($this->campaign)();

    $this->get(route('communications.campaigns.show', $campaign))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('communications/admin/campaign')
        ->where('audience.counts', ['matching' => 6, 'recipients' => 2, 'withoutAddress' => 1, 'withoutConsent' => 2, 'bounced' => 0, 'sameAddress' => 1]));

    ($this->minute)();
    expect(CustomerMessage::query()->count())->toBe(0);

    ($this->send)($campaign)->assertSessionHasNoErrors();
    ($this->minute)(3);

    expect(($this->receivers)())->toBe(['ada@example.com', 'cid@example.com'])
        ->and($campaign->refresh()->status)->toBe(CampaignStatus::Sent)
        ->and(CustomerMessage::query()->first())->subject->toBe('Offer for Ada')->is_marketing->toBeTrue()->sent_by->toBeNull()
        ->and(CustomerMessage::query()->first()->body)->toContain('Hi Ada', '/m/', '+61 3 5550 0100');
});

test('the filters of the contacts list choose the customers', function () {
    ($this->customer)('ada@example.com', changes: ['locality' => 'Melbourne']);
    ($this->customer)('bea@example.com', changes: ['locality' => 'Geelong']);
    $filters = [['filter' => 'locality', 'operator' => 'contains', 'value' => 'geel']];

    $this->postJson(route('communications.campaigns.audience'), ['filters' => $filters])->assertOk()->assertJsonPath('counts.recipients', 1);
    ($this->send)(($this->campaign)(['filters' => $filters]));
    ($this->minute)();

    expect(($this->receivers)())->toBe(['bea@example.com']);
});

test('a filter that does not exist is refused', function () {
    $this->post(route('communications.campaigns.store'), ['name' => 'Winter', 'subject' => 'Hi', 'body' => 'Hi', 'filters' => [['filter' => 'nope', 'operator' => 'is_true']]])
        ->assertSessionHasErrors('filters.0.filter');

    expect(EmailCampaign::query()->count())->toBe(0);
});

test('a filter that stopped working pauses the campaign instead of writing to more people', function () {
    $contact = ($this->customer)('ada@example.com');
    $contact->attachTags(['VIP'], $this->admin);
    ($this->customer)('bea@example.com');
    $campaign = ($this->campaign)(['filters' => [['filter' => 'tags', 'operator' => 'has_any_of', 'value' => [(string) Tag::query()->sole()->id]]]]);
    ($this->send)($campaign);
    EmailCampaign::query()->update(['filters' => json_encode([['filter' => 'cf.gone', 'operator' => 'is_true']])]);

    ($this->minute)();

    expect(($this->receivers)())->toBe([])
        ->and($campaign->refresh())->status->toBe(CampaignStatus::Paused)->pause_reason->not->toBeNull();
    $this->get(route('communications.campaigns.show', $campaign))->assertOk();
    $this->post(route('communications.campaigns.resume', $campaign))->assertSessionHasErrors('campaign');
});

test('emails keep to the pace of the settings, across campaigns', function () {
    storeSettings(FollowUpSettings::class, ['campaign_emails_per_hour' => 90]);
    foreach (range(1, 10) as $number) {
        ($this->customer)("customer{$number}@example.com");
    }
    ($this->send)(($this->campaign)());
    ($this->send)(($this->campaign)());

    ($this->minute)(2);
    expect(($this->receivers)())->toHaveCount(3);

    ($this->minute)(20);
    expect(($this->receivers)())->toHaveCount(20);
});

test('a paused campaign goes on with those who have not got it', function () {
    storeSettings(FollowUpSettings::class, ['campaign_emails_per_hour' => 60]);
    ($this->customer)('ada@example.com');
    ($this->customer)('bea@example.com');
    $campaign = ($this->campaign)();
    ($this->send)($campaign);
    ($this->minute)();

    $this->post(route('communications.campaigns.stop', $campaign))->assertSessionHasNoErrors();
    ($this->minute)(3);
    expect(($this->receivers)())->toBe(['ada@example.com']);

    $this->post(route('communications.campaigns.resume', $campaign))->assertSessionHasNoErrors();
    ($this->minute)(3);
    expect(($this->receivers)())->toBe(['ada@example.com', 'bea@example.com']);
});

test('who unsubscribes or withdraws before their turn gets nothing', function () {
    storeSettings(FollowUpSettings::class, ['campaign_emails_per_hour' => 60]);
    ($this->customer)('ada@example.com');
    $bea = ($this->customer)('bea@example.com');
    ($this->customer)('cid@example.com');
    ($this->send)(($this->campaign)());
    ($this->minute)();

    app(OptOutOfMarketing::class)->byUser($this->admin, $bea);
    ($this->minute)(3);

    expect(($this->receivers)())->toBe(['ada@example.com', 'cid@example.com']);
});

test('a scheduled campaign waits for its time in the timezone of the business', function () {
    ($this->customer)('ada@example.com');
    $campaign = ($this->campaign)();

    ($this->send)($campaign, '2027-02-01T14:00')->assertSessionHasErrors('scheduled_at');
    // 09:00 in Melbourne is 22:00 the day before in UTC.
    ($this->send)($campaign, '2027-02-02T09:00')->assertSessionHasNoErrors();
    expect($campaign->refresh())->status->toBe(CampaignStatus::Scheduled)->scheduled_at->toIso8601ZuluString()->toBe('2027-02-01T22:00:00Z');

    $this->travelTo(CarbonImmutable::parse('2027-02-01T21:59:00Z'));
    ($this->minute)();
    expect(($this->receivers)())->toBe([]);

    ($this->minute)();
    expect(($this->receivers)())->toBe(['ada@example.com']);
});

test('taking a scheduled campaign back makes it a draft', function () {
    ($this->customer)('ada@example.com');
    $campaign = ($this->campaign)();
    ($this->send)($campaign, '2027-02-02T09:00');

    $this->post(route('communications.campaigns.stop', $campaign))->assertSessionHasNoErrors();
    $this->travel(2)->days();
    ($this->minute)();

    expect($campaign->refresh()->status)->toBe(CampaignStatus::Draft)->and(($this->receivers)())->toBe([]);
});

test('a campaign is not sent to nobody, or without a way to reach the business', function () {
    $campaign = ($this->campaign)();
    ($this->send)($campaign)->assertSessionHasErrors('campaign');

    ($this->customer)('ada@example.com');
    Setting::query()->where('group', BusinessSettings::group())->delete();
    Cache::flush();
    app()->forgetScopedInstances();
    ($this->send)($campaign)->assertSessionHasErrors('campaign');

    expect($campaign->refresh()->status)->toBe(CampaignStatus::Draft);
});

test('only a draft can be changed, deleted or sent', function (string $method, string $route) {
    ($this->customer)('ada@example.com');
    $campaign = ($this->campaign)();
    ($this->send)($campaign);

    $this->{$method}(route("communications.campaigns.{$route}", $campaign), ['name' => 'Other', 'subject' => 'Other', 'body' => 'Other'])->assertSessionHasErrors('campaign');

    expect($campaign->refresh()->name)->toBe('Winter');
})->with([['put', 'update'], ['post', 'remove'], ['post', 'send']]);

test('the campaign goes only to customers the sender may see, and stops when they leave', function () {
    $office = salesOffice();
    $role = $office['agent']->roles->first();
    grantPermissions($role, [EmailCampaign::PERMISSION]);
    $agent = User::query()->findOrFail($office['agent']->id);
    ($this->customer)('mine@example.com', changes: ['owner_id' => $agent->id]);
    ($this->customer)('other@example.com');
    $this->actingAs($agent);
    ($this->send)(($this->campaign)())->assertSessionHasNoErrors();
    ($this->minute)();
    expect(($this->receivers)())->toBe(['mine@example.com']);

    $campaign = EmailCampaign::factory()->sendingBy($agent)->create();
    $agent->forceFill(['deactivated_at' => now()])->save();
    ($this->minute)();

    expect($campaign->refresh()->status)->toBe(CampaignStatus::Paused)->and(($this->receivers)())->toHaveCount(1);
});

test('a mail server that takes nothing pauses the campaign', function () {
    ($this->customer)('ada@example.com');
    $campaign = EmailCampaign::factory()->sendingBy($this->admin)->create();
    CustomerMessage::factory()->count(20)->failed('Refused')->create(['about_type' => EmailCampaign::ALIAS, 'about_id' => $campaign->id]);

    ($this->minute)();
    expect($campaign->refresh()->status)->toBe(CampaignStatus::Paused);

    $this->travel(1)->hours();
    $this->post(route('communications.campaigns.resume', $campaign))->assertSessionHasNoErrors();
    ($this->minute)();
    expect(($this->receivers)())->toBe(['ada@example.com']);
});

test('the results count opened emails and customers who unsubscribed with the link', function () {
    ($this->customer)('ada@example.com');
    ($this->customer)('bea@example.com');
    $campaign = ($this->campaign)();
    ($this->send)($campaign);
    ($this->minute)();
    $token = CustomerMessage::query()->firstOrFail()->link_token;

    $this->get(route('communications.opened', $token))->assertOk();
    $this->post(route('communications.unsubscribe.store', $token));

    $this->get(route('communications.campaigns.show', $campaign))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('communications/admin/campaign-results')
        ->where('campaign.results', ['queued' => 0, 'sent' => 2, 'failed' => 0, 'skipped' => 0, 'delivered' => 0, 'bounced' => 0, 'complained' => 0, 'opened' => 1, 'unsubscribed' => 1]));
    $this->get(route('communications.campaigns.index'))->assertInertia(fn (AssertableInertia $page) => $page->where('campaigns.data.0.results.sent', 2));
});

test('a test email goes to the user only and is not kept', function () {
    Mail::fake();
    ($this->customer)('ada@example.com');

    $this->post(route('communications.campaigns.test', ($this->campaign)()))->assertSessionHasNoErrors();

    Mail::assertSent(CustomerEmail::class, 1);
    Mail::assertSent(CustomerEmail::class, fn (CustomerEmail $mail): bool => $mail->hasTo($this->admin->email) && str_contains($mail->render(), 'Hi Alex'));
    expect(CustomerMessage::query()->count())->toBe(0);
});

test('a copy is a new draft, and a draft can be deleted', function () {
    ($this->customer)('ada@example.com');
    $campaign = ($this->campaign)();
    ($this->send)($campaign);
    ($this->minute)();

    $this->post(route('communications.campaigns.copy', $campaign));
    $copy = EmailCampaign::query()->latest('id')->firstOrFail();
    expect($copy)->status->toBe(CampaignStatus::Draft)->subject->toBe($campaign->subject)->last_contact_id->toBe(0);

    $this->post(route('communications.campaigns.remove', $copy))->assertSessionHasNoErrors();
    expect(EmailCampaign::query()->sole()->id)->toBe($campaign->id);
});

test('campaigns are for people with the permission', function () {
    $campaign = EmailCampaign::factory()->create();
    $this->actingAs(staffMember(DefaultRole::Manager));

    $this->get(route('communications.campaigns.index'))->assertForbidden();
    $this->post(route('communications.campaigns.send', $campaign))->assertForbidden();
});
