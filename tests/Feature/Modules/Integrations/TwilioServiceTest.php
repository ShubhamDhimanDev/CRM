<?php

use App\Modules\Activities\Enums\CallOutcome;
use App\Modules\Activities\Models\Activity;
use App\Modules\Activities\Models\PhoneCall;
use App\Modules\Communications\Data\MessageNotDelivered;
use App\Modules\Communications\Data\TextMessage;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Integrations\Adapters\Twilio\TwilioConnectionChecker;
use App\Modules\Integrations\Adapters\Twilio\TwilioSms;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
| What the CRM asks of Twilio, with simulated answers (TASK-0340, TASK-0341).
*/

beforeEach(function () {
    Http::preventStrayRequests();
    config(['app.url' => 'https://crm.example.com']);
    $this->sid = 'AC'.str_repeat('a', 32);
    $this->connect = fn (array $settings = []): IntegrationConnection => IntegrationConnection::factory()->forProvider('twilio')
        ->withCredentials(['auth_token' => 'token-1'])
        ->create(['settings' => ['account_sid' => $this->sid, 'sms_sender' => '+61 480 000 000', 'phone_number' => '+61380000000', ...$settings]]);
    $this->user = staffMember(DefaultRole::Admin);
    $this->user->update(['phone' => '+61400000009']);
    $this->contact = Contact::factory()->create(['phone' => '0412 345 678', 'phone_e164' => '+61412345678']);
    $this->startCall = fn () => $this->actingAs($this->user)->post(route('activities.timeline.phone-calls.store', ['target' => Contact::ALIAS, 'id' => $this->contact->id]));
});

it('sends an SMS from the number of the business and asks for a report', function () {
    ($this->connect)();
    Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM1'], 201)]);

    expect(app(TwilioSms::class)->send(new TextMessage('+61412345678', 'Hi', 'message-7', tracksDelivery: true)))->toBe('SM1');

    Http::assertSent(fn (Request $request): bool => $request->url() === "https://api.twilio.com/2010-04-01/Accounts/{$this->sid}/Messages.json"
        && $request->hasHeader('Authorization', 'Basic '.base64_encode("{$this->sid}:token-1"))
        && $request->data() === ['To' => '+61412345678', 'From' => '+61480000000', 'Body' => 'Hi', 'StatusCallback' => 'https://crm.example.com/webhooks/twilio?report=message&reference=message-7']);
});

it('says why Twilio refused an SMS, and whether a later try may help', function (int $status, array $answer, bool $isFinal, ?string $reason) {
    ($this->connect)();
    Http::fake(['api.twilio.com/*' => Http::response($answer, $status)]);

    try {
        app(TwilioSms::class)->send(new TextMessage('+61412345678', 'Hi', 'message-7'));
        $this->fail('Nothing was refused.');
    } catch (MessageNotDelivered $exception) {
        expect($exception->isFinal)->toBe($isFinal);
        $reason === null ?: expect($exception->getMessage())->toBe($reason);
    }
})->with([
    'opted out at Twilio' => [400, ['code' => 21610, 'message' => 'Attempt to send to unsubscribed recipient'], true, 'The customer replied STOP, so Twilio sends no SMS to this number.'],
    'out of order' => [503, [], false, null],
]);

it('can be answered only when the sender is a number', function (string $sender, bool $isAvailable, bool $takesReplies) {
    ($this->connect)(['sms_sender' => $sender]);

    expect(app(TwilioSms::class))->isAvailable()->toBe($isAvailable)->acceptsReplies()->toBe($takesReplies);
})->with([
    'a number' => ['+61480000000', true, true],
    'a name' => ['Our shop', true, false],
    'none' => ['', false, false],
]);

it('calls the user first, then the customer, and logs the call when it is over', function () {
    ($this->connect)();
    Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'CA1'], 201)]);

    ($this->startCall)()->assertSessionHasNoErrors();

    $call = PhoneCall::query()->sole();
    Http::assertSent(fn (Request $request): bool => $request['To'] === '+61400000009' && $request['From'] === '+61380000000'
        && str_contains($request['Twiml'], 'callerId="+61380000000"') && str_contains($request['Twiml'], '<Number>+61412345678</Number>')
        && str_contains($request['Twiml'], "report=call_result&amp;reference={$call->id}"));

    $values = ['CallSid' => 'CA1', 'DialCallDuration' => '61', 'DialCallStatus' => 'completed'];
    $query = "report=call_result&reference={$call->id}";
    $signed = "https://crm.example.com/webhooks/twilio?{$query}CallSidCA1DialCallDuration61DialCallStatuscompleted";
    $this->call('POST', "/webhooks/twilio?{$query}", $values, server: [
        'CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'HTTP_X_TWILIO_SIGNATURE' => base64_encode(hash_hmac('sha1', $signed, 'token-1', true)),
    ], content: http_build_query($values))->assertOk();

    expect($call->refresh())->outcome->toBe(CallOutcome::Connected)->seconds->toBe(61)
        ->and(Activity::query()->where('type', 'activities.call')->sole())->actor_id->toBe($this->user->id)->contact_id->toBe($this->contact->id);
});

it('does not call without a service, an own phone or a number of the customer', function (Closure $prepare, string $message) {
    $prepare->call($this);

    ($this->startCall)()->assertSessionHasErrors(['call' => $message]);

    Http::assertNothingSent();
})->with([
    'no service' => [fn () => null, 'No phone service is connected.'],
    'no number for calls' => [fn () => ($this->connect)(['phone_number' => '']), 'No phone service is connected.'],
    'no own phone' => [function () {
        ($this->connect)();
        $this->user->update(['phone' => null]);
    }, 'Add your own phone number to your profile first. It rings before the customer is called.'],
    'customer without a number' => [function () {
        ($this->connect)();
        $this->contact->update(['phone' => null, 'phone_e164' => null]);
    }, 'The customer has no phone number that can be called.'],
    'an install Twilio cannot reach' => [function () {
        ($this->connect)();
        config(['app.url' => 'http://localhost']);
    }, 'Calls work only on an install that Twilio can reach over https.'],
]);

it('shows the user why Twilio refused the call', function () {
    ($this->connect)();
    Http::fake(['api.twilio.com/*' => Http::response(['code' => 21215], 400)]);

    ($this->startCall)()->assertSessionHasErrors(['call' => 'Twilio may not reach this country. Allow it under Geographic permissions in Twilio.']);

    expect(PhoneCall::query()->sole()->ended_at)->not->toBeNull();
});

it('lets nobody call a customer they may not change', function () {
    ($this->connect)();
    $technician = staffMember(DefaultRole::FieldTechnician);

    $this->actingAs($technician)->post(route('activities.timeline.phone-calls.store', ['target' => Contact::ALIAS, 'id' => $this->contact->id]))->assertForbidden();

    Http::assertNothingSent();
});

it('checks the keys and numbers of a connection', function (array $settings, int $status, array $answer, ?string $problem) {
    $connection = ($this->connect)($settings);
    Http::fake(['api.twilio.com/*' => Http::response($answer, $status)]);

    $result = app(TwilioConnectionChecker::class)->check($connection);

    expect($result->successful)->toBe($problem === null)->and($result->message)->toBe($problem);
})->with([
    'all right' => [[], 200, ['status' => 'active'], null],
    'suspended' => [[], 200, ['status' => 'suspended'], 'The Twilio account is suspended or closed.'],
    'wrong token' => [[], 401, ['code' => 20003], 'The Account SID and auth token were not accepted.'],
    'not an Account SID' => [['account_sid' => 'SK1'], 200, [], 'This is not an Account SID. It starts with AC and has 34 characters.'],
    'a sender that is too long' => [['sms_sender' => 'Our lovely shop'], 200, [], 'The SMS sender has to be a number such as +61400000000, or a name of up to 11 letters and digits.'],
    'a local number for calls' => [['phone_number' => '0380000000'], 200, [], 'The number for calls has to start with + and the country code.'],
]);
