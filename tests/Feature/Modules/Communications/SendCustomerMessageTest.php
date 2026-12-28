<?php

use App\Modules\Activities\Models\Activity;
use App\Modules\Communications\Actions\SendCustomerMessage;
use App\Modules\Communications\Data\MessageNotDelivered;
use App\Modules\Communications\Data\OutgoingMessage;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Jobs\SendCustomerSms;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Scheduling\Models\Booking;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Modules\Communications\Fixtures\FakeSmsService;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['timezone' => 'Australia/Sydney', 'currency' => 'AUD']);
    MessageTemplate::factory()->create(['key' => 'booking_confirmation', 'subject' => 'Booked', 'body' => 'Hi {{ contact.first_name | "there" }}']);
    MessageTemplate::factory()->sms()->create(['key' => 'booking_confirmation', 'body' => 'Booked, {{ contact.first_name | "there" }}']);
    $this->send = function (Contact $contact, ?string $key = null): CustomerMessage {
        $booking = Booking::factory()->create(['contact_id' => $contact->id]);

        return app(SendCustomerMessage::class)->handle(new OutgoingMessage(template: 'booking_confirmation', subject: $booking, contact: $contact, context: $booking->deal, idempotencyKey: $key));
    };
    $this->channels = fn (): array => CustomerMessage::query()->orderBy('id')->get()->map(fn (CustomerMessage $message): string => "{$message->channel->value}:{$message->status->value}")->all();
});

test('a customer gets an email, and an SMS as well while a service is connected', function (bool $hasSms, array $expected) {
    $sms = FakeSmsService::register();
    $sms->isAvailable = $hasSms;

    ($this->send)(Contact::factory()->create(['first_name' => 'Ada', 'phone_e164' => '+61412345678']));

    expect(($this->channels)())->toBe($expected);

    if ($hasSms) {
        expect($sms->sent[0])->to->toBe('+61412345678')->text->toBe('Booked, Ada')
            ->and(CustomerMessage::query()->where('channel', ChannelType::Sms)->sole()->provider_message_id)->toBe('sms-1');
    }
})->with([
    'connected' => [true, ['sms:sent', 'email:sent']],
    'not connected' => [false, ['email:sent']],
]);

test('a customer with only a phone number gets only the SMS, one with only an email only that', function () {
    FakeSmsService::register();

    ($this->send)(Contact::factory()->phoneOnly()->create());
    ($this->send)(Contact::factory()->emailOnly()->create());

    expect(($this->channels)())->toBe(['sms:sent', 'email:sent']);
});

test('a customer who cannot be reached is skipped with the reason on the timeline', function () {
    $message = ($this->send)(Contact::factory()->phoneOnly()->create());

    expect($message->status)->toBe(MessageStatus::Skipped)
        ->and($message->error)->toBe('The contact has no email address.')
        ->and(Activity::query()->where('type', SendCustomerMessage::EMAIL_NOT_SENT)->count())->toBe(1);
});

test('the same key sends once on each channel', function () {
    $sms = FakeSmsService::register();
    $contact = Contact::factory()->create();

    $first = ($this->send)($contact, 'booking:1:confirm');
    $second = ($this->send)($contact, 'booking:1:confirm');

    expect($second->id)->toBe($first->id)
        ->and($sms->sent)->toHaveCount(1)
        ->and(($this->channels)())->toBe(['sms:sent', 'email:sent']);
});

test('an SMS the service refuses for good is failed, one it may take later stays queued', function (bool $isFinal, MessageStatus $status) {
    Queue::fake([SendCustomerSms::class]);
    $sms = FakeSmsService::register();
    $sms->failure = new MessageNotDelivered('The number does not exist.', $isFinal);
    ($this->send)(Contact::factory()->phoneOnly()->create());
    $message = CustomerMessage::query()->sole();
    $job = (new SendCustomerSms($message->id))->withFakeQueueInteractions();

    try {
        app()->call([$job, 'handle']);
        $job->assertFailedWith(MessageNotDelivered::class);
        $job->failed($sms->failure);
    } catch (MessageNotDelivered) {
        $job->assertNotFailed();
    }

    expect($message->refresh()->status)->toBe($status)->and($message->error)->toBe($isFinal ? 'The number does not exist.' : null);
})->with([[true, MessageStatus::Failed], [false, MessageStatus::Queued]]);

test('a message already sent is not sent again when its job runs twice', function () {
    $sms = FakeSmsService::register();
    ($this->send)(Contact::factory()->phoneOnly()->create());

    SendCustomerSms::dispatchSync(CustomerMessage::query()->sole()->id);

    expect($sms->sent)->toHaveCount(1);
});

test('switched off texts are not sent', function () {
    MessageTemplate::query()->update(['is_active' => false]);

    expect(($this->send)(Contact::factory()->create())->status)->toBe(MessageStatus::Skipped);
});
