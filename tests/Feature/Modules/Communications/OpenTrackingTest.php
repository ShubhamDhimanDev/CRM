<?php

use App\Modules\Activities\Models\Activity;
use App\Modules\Communications\Actions\RecordMessageOpened;
use App\Modules\Communications\Actions\SendCustomerMessage;
use App\Modules\Communications\Data\OutgoingMessage;
use App\Modules\Communications\Data\Settings\FollowUpSettings;
use App\Modules\Communications\Mail\CustomerEmail;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    MessageTemplate::factory()->create(['key' => 'lead_acknowledgement', 'subject' => 'Thank you', 'body' => 'Hi']);
    $this->send = function (): CustomerMessage {
        $deal = Deal::factory()->create();

        return app(SendCustomerMessage::class)->handle(new OutgoingMessage(template: 'lead_acknowledgement', subject: $deal, contact: $deal->contact, context: $deal))->refresh();
    };
});

test('the first opening of an email is noted on the timeline, later ones are counted', function () {
    $message = ($this->send)();

    $this->freezeSecond();
    $this->get(route('communications.opened', $message->link_token))->assertOk()->assertHeader('Content-Type', 'image/gif')->assertCookieMissing(config('session.cookie'));
    $opened = now();
    $this->travel(1)->hours();
    $this->get(route('communications.opened', $message->link_token))->assertOk();

    $message->refresh();
    expect($message->opened_at?->equalTo($opened))->toBeTrue()
        ->and($message->open_count)->toBe(2)
        ->and(Activity::query()->where('type', RecordMessageOpened::EMAIL_OPENED)->count())->toBe(1);
});

test('an unknown address gets the same picture', function () {
    $this->get(route('communications.opened', str_repeat('a', 40)))->assertOk()->assertHeader('Content-Type', 'image/gif');
});

test('the picture is left out while tracking is off', function (bool $isOn) {
    Mail::fake();
    storeSettings(FollowUpSettings::class, ['track_opens' => $isOn]);
    ($this->send)();

    Mail::assertSent(CustomerEmail::class, fn (CustomerEmail $mail): bool => str_contains($mail->render(), '/open') === $isOn);
})->with([true, false]);

test('an admin sets the review link, which must be a safe web address', function () {
    $this->actingAs(staffMember(DefaultRole::Admin));
    $section = ['module' => 'communications', 'section' => 'follow-up'];
    $values = ['review_url' => 'https://example.com/review', 'review_interval_days' => 90, 'track_opens' => false, 'campaign_emails_per_hour' => 60];

    $this->get(route('admin.settings.edit', $section))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('communications/admin/settings/follow-up')
        ->where('values', ['review_url' => null, 'review_interval_days' => 180, 'track_opens' => true, 'campaign_emails_per_hour' => 500]));
    $this->put(route('admin.settings.update', $section), [...$values, 'review_url' => 'javascript:alert(1)'])->assertSessionHasErrors('review_url');
    $this->put(route('admin.settings.update', $section), $values)->assertSessionHasNoErrors();

    $this->get(route('admin.settings.edit', $section))->assertInertia(fn (AssertableInertia $page) => $page->where('values', $values));
});
