<?php

use App\Modules\Activities\Actions\EndPhoneCall;
use App\Modules\Activities\Data\Settings\PhoneSettings;
use App\Modules\Activities\Enums\CallOutcome;
use App\Modules\Activities\Listeners\NotifyMissedCall;
use App\Modules\Activities\Models\Activity;
use App\Modules\Activities\Models\PhoneCall;
use App\Modules\Communications\Actions\ReceiveCustomerText;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Models\ConsentRecord;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Queries\MarketingConsent;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Integrations\Enums\WebhookStatus;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Models\WebhookCall;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

/*
| Twilio's webhooks as Twilio sends them, signed with the auth token of the
| connection (TASK-0340 to TASK-0342). Nothing is sent to Twilio.
*/

beforeEach(function () {
    Http::preventStrayRequests();
    Mail::fake();
    config(['app.url' => 'https://crm.example.com']);
    storeSettings(RegionalSettings::class, ['locale' => 'en_AU', 'currency' => 'AUD', 'timezone' => 'Australia/Melbourne']);
    storeSettings(PhoneSettings::class, ['forward_to' => ['+61400000001', '+61400000002'], 'ring_seconds' => 15, 'missed_message' => 'We call you back & soon.']);
    $this->connection = IntegrationConnection::factory()->forProvider('twilio')
        ->withCredentials(['auth_token' => 'token-1'])
        ->create(['settings' => ['account_sid' => 'AC'.str_repeat('a', 32), 'sms_sender' => '+61480000000', 'phone_number' => '+61380000000']]);
    $this->pipeline = Pipeline::factory()->default()->withStages()->create();
    $this->source = LeadSource::query()->where('key', LeadSource::PHONE)->first()
        ?? LeadSource::factory()->create(['key' => LeadSource::PHONE, 'type' => SourceType::Phone]);
    $this->owner = staffMember(DefaultRole::Admin);
    $this->contact = fn (): Contact => Contact::factory()->create(['first_name' => 'Ada', 'phone' => '0412 345 678', 'phone_e164' => '+61412345678', 'owner_id' => $this->owner->id]);
    $this->deal = fn (Contact $contact): Deal => Deal::factory()->create(['pipeline_id' => $this->pipeline->id, 'stage_id' => $this->pipeline->stages()->orderBy('position')->firstOrFail()->id, 'contact_id' => $contact->id, 'owner_id' => $this->owner->id]);
});

/**
 * @param  array<string, string>  $values
 */
function twilioSends(array $values, string $query = '', string $token = 'token-1'): TestResponse
{
    $signed = 'https://crm.example.com/webhooks/twilio'.($query === '' ? '' : "?{$query}");
    ksort($values, SORT_STRING);

    foreach ($values as $key => $value) {
        $signed .= $key.$value;
    }

    return test()->call('POST', '/webhooks/twilio'.($query === '' ? '' : "?{$query}"), $values, server: [
        'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
        'HTTP_X_TWILIO_SIGNATURE' => base64_encode(hash_hmac('sha1', $signed, $token, true)),
    ], content: http_build_query($values));
}

/**
 * @param  array<string, string>  $values
 * @return array<string, string>
 */
function incomingSms(string $text, array $values = []): array
{
    return ['MessageSid' => 'SM1', 'From' => '+61412345678', 'To' => '+61480000000', 'Body' => $text, 'NumMedia' => '0', ...$values];
}

/**
 * @param  array<string, string>  $values
 * @return array<string, string>
 */
function incomingCall(array $values = []): array
{
    return ['CallSid' => 'CA1', 'From' => '+61412345678', 'To' => '+61380000000', 'CallStatus' => 'ringing', 'Direction' => 'inbound', ...$values];
}

it('refuses what is not signed with the auth token', function () {
    twilioSends(incomingSms('Hi'), token: 'another')->assertUnauthorized();

    expect(LeadSubmission::query()->count())->toBe(0);
});

it('signs the query too, so nobody can change what is reported about', function () {
    $message = CustomerMessage::factory()->sent()->create(['channel' => ChannelType::Sms]);
    $values = ['MessageSid' => 'SM1', 'MessageStatus' => 'failed'];
    $signature = base64_encode(hash_hmac('sha1', 'https://crm.example.com/webhooks/twilio?report=message&reference=message-999MessageSidSM1MessageStatusfailed', 'token-1', true));

    $this->call('POST', "/webhooks/twilio?report=message&reference=message-{$message->id}", $values, server: ['CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'HTTP_X_TWILIO_SIGNATURE' => $signature], content: http_build_query($values))->assertUnauthorized();

    expect($message->refresh()->status)->toBe(MessageStatus::Sent);
});

it('puts an SMS of a customer on their open deal once and tells the owner', function () {
    $deal = ($this->deal)(($this->contact)());

    twilioSends(incomingSms('Can you come at 3?'))->assertOk()->assertHeader('Content-Type', 'text/xml; charset=UTF-8')->assertSee('<Response></Response>', false);
    twilioSends(incomingSms('Can you come at 3?'))->assertOk();

    expect(Activity::query()->where('type', ReceiveCustomerText::RECEIVED)->sole())->body->toBe('Can you come at 3?')->context_id->toBe($deal->id)
        ->and(alertedUsers(ReceiveCustomerText::NOTIFICATION))->toBe([$this->owner->id])
        ->and(LeadSubmission::query()->count())->toBe(0);
});

it('makes a lead of an SMS from an unknown number', function () {
    twilioSends(incomingSms('Do you sell size 18?'))->assertOk();

    expect(Deal::query()->sole())->title->toBe('SMS from +61412345678')
        ->and(Deal::query()->sole()->contact->phone_e164)->toBe('+61412345678')
        ->and(LeadSubmission::query()->sole()->source_id)->toBe($this->source->id);
});

it('makes no lead while the lead source is off', function () {
    $this->source->update(['is_active' => false]);

    twilioSends(incomingSms('Do you sell size 18?'))->assertOk();

    expect(Deal::query()->count())->toBe(0);
});

it('ends marketing when the customer replies STOP, and only then', function (string $text, array $values, bool $isAllowed) {
    $contact = ($this->contact)();
    ConsentRecord::factory()->for($contact)->forSms()->create();

    twilioSends(incomingSms($text, $values))->assertOk();

    expect(app(MarketingConsent::class)->constrain(Contact::query()->whereKey($contact->id), channel: ChannelType::Sms)->exists())->toBe($isAllowed);
})->with([
    'the word' => [' Stop. ', [], false],
    'Twilio noticed it' => ['Arret', ['OptOutType' => 'STOP'], false],
    'the word in a sentence' => ['Please stop by at 3', [], true],
]);

it('makes no lead of a STOP from an unknown number', function () {
    twilioSends(incomingSms('STOP'))->assertOk();

    expect(Deal::query()->count())->toBe(0);
});

it('notes whether an SMS arrived', function (array $values, MessageStatus $status, bool $isDelivered, ?string $error) {
    $message = CustomerMessage::factory()->sent()->create(['channel' => ChannelType::Sms]);

    twilioSends(['MessageSid' => 'SM1', ...$values], "report=message&reference=message-{$message->id}")->assertOk();

    expect($message->refresh())->status->toBe($status)->error->toBe($error)
        ->and($message->delivered_at !== null)->toBe($isDelivered);
})->with([
    'on its way' => [['MessageStatus' => 'sent'], MessageStatus::Sent, false, null],
    'delivered' => [['MessageStatus' => 'delivered'], MessageStatus::Sent, true, null],
    'phone switched off' => [['MessageStatus' => 'undelivered', 'ErrorCode' => '30003'], MessageStatus::Failed, false, 'The phone was switched off or out of reach.'],
    'unknown reason' => [['MessageStatus' => 'failed', 'ErrorCode' => '39999'], MessageStatus::Failed, false, 'The phone company did not deliver it. (39999)'],
]);

it('rings the phones of the business', function () {
    $response = twilioSends(incomingCall())->assertOk();

    expect($response->getContent())->toContain(
        'action="https://crm.example.com/webhooks/twilio?report=call_result"', 'timeout="15"',
        '<Number>+61400000001</Number><Number>+61400000002</Number>',
    );
});

it('makes a lead of a missed call from an unknown number and says so to the caller', function (string $status) {
    twilioSends(incomingCall());
    $response = twilioSends(incomingCall(['CallStatus' => 'in-progress', 'DialCallStatus' => $status]), 'report=call_result')->assertOk();
    twilioSends(incomingCall(['CallStatus' => 'completed']))->assertOk();

    expect($response->getContent())->toContain('<Say language="en-AU">We call you back &amp; soon.</Say>')
        ->and(Deal::query()->sole())->title->toBe('Missed call from +61412345678')
        ->and(PhoneCall::query()->sole()->contact_id)->toBe(null);
})->with(['no-answer', 'busy', 'failed']);

it('makes a lead when the caller hangs up before anybody answers', function () {
    twilioSends(incomingCall());
    twilioSends(incomingCall(['CallStatus' => 'completed']))->assertOk();

    expect(Deal::query()->count())->toBe(1);
});

it('counts every call as missed while no phone is set', function () {
    $this->actingAs($this->owner)->put(route('admin.settings.update', ['module' => 'activities', 'section' => 'phone']), PhoneSettings::defaults())->assertSessionHasNoErrors();

    expect(twilioSends(incomingCall())->getContent())->toContain('<Say', '<Hangup/>')->not->toContain('<Dial')
        ->and(Deal::query()->count())->toBe(1);
});

it('tells the owner of the open deal about a missed call and makes no second lead', function () {
    $deal = ($this->deal)(($this->contact)());

    twilioSends(incomingCall());
    twilioSends(incomingCall(['DialCallStatus' => 'no-answer']), 'report=call_result');

    expect(Activity::query()->where('type', EndPhoneCall::MISSED)->sole()->context_id)->toBe($deal->id)
        ->and(alertedUsers(NotifyMissedCall::TYPE))->toBe([$this->owner->id])
        ->and(Deal::query()->count())->toBe(1);
});

it('logs an answered call on the customer and makes no lead', function () {
    $contact = ($this->contact)();

    twilioSends(incomingCall());
    $response = twilioSends(incomingCall(['DialCallStatus' => 'completed', 'DialCallDuration' => '125']), 'report=call_result');
    twilioSends(incomingCall(['CallStatus' => 'completed']));

    expect($response->getContent())->toContain('<Hangup/>')->not->toContain('<Say')
        ->and(Activity::query()->where('type', 'activities.call')->sole())->contact_id->toBe($contact->id)->properties->duration_minutes->toBe(2)
        ->and(PhoneCall::query()->sole()->outcome)->toBe(CallOutcome::Connected)
        ->and(Deal::query()->count())->toBe(0);
});

it('ignores a caller who hides their number', function () {
    twilioSends(incomingCall(['From' => 'anonymous']))->assertOk();

    expect(PhoneCall::query()->count())->toBe(0)
        ->and(WebhookCall::query()->sole()->status)->toBe(WebhookStatus::Ignored);
});
