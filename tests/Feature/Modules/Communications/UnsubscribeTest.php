<?php

use App\Models\User;
use App\Modules\Activities\Models\Activity;
use App\Modules\Communications\Actions\AllowMarketing;
use App\Modules\Communications\Actions\OptOutOfMarketing;
use App\Modules\Communications\Actions\SendCustomerMessage;
use App\Modules\Communications\Data\OutgoingMessage;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Jobs\SendCustomerEmail;
use App\Modules\Communications\Mail\CustomerEmail;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\MarketingOptOut;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Communications\Queries\MarketingConsent;
use App\Modules\Contacts\Actions\EraseContact;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    MessageTemplate::factory()->create(['key' => 'win_back', 'subject' => 'Still interested?', 'body' => 'Hi {{ contact.first_name | "there" }}']);
    MessageTemplate::factory()->create(['key' => 'lead_acknowledgement', 'subject' => 'Thank you', 'body' => 'Hi']);
    $this->contact = Contact::factory()->create(['first_name' => 'Ada', 'email' => 'ada@example.com', 'email_normalized' => 'ada@example.com']);
    $this->deal = Deal::factory()->for($this->contact)->create();
    $this->send = fn (string $template = 'win_back', ?Deal $deal = null): CustomerMessage => app(SendCustomerMessage::class)
        ->handle(new OutgoingMessage(template: $template, subject: $deal ?? $this->deal, contact: ($deal ?? $this->deal)->contact, context: $deal ?? $this->deal))
        ->refresh();
});

test('only a follow-up email carries the unsubscribe link and headers', function () {
    Mail::fake();
    $followUp = ($this->send)();
    $acknowledgement = ($this->send)('lead_acknowledgement');
    $url = route('communications.unsubscribe.show', ['token' => $followUp->link_token]);

    Mail::assertSent(CustomerEmail::class, function (CustomerEmail $mail) use ($followUp, $url): bool {
        $html = $mail->render();

        return $mail->hasTo('ada@example.com') && str_contains($html, $url)
            && $mail->headers()->text === ['List-Unsubscribe' => "<{$url}>", 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click']
            && $followUp->is_marketing;
    });
    Mail::assertSent(CustomerEmail::class, fn (CustomerEmail $mail): bool => ! str_contains($mail->render(), '/m/'.$acknowledgement->link_token.'"') && $mail->headers()->text === []);
});

test('opening the page changes nothing, the button on it unsubscribes', function () {
    $token = ($this->send)()->link_token;

    $this->get(route('communications.unsubscribe.show', $token))
        ->assertOk()
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertInertia(fn (AssertableInertia $page) => $page->component('communications/public/unsubscribe')->where('isUnsubscribed', false));
    expect(MarketingOptOut::query()->count())->toBe(0);

    $this->post(route('communications.unsubscribe.store', $token))->assertRedirect(route('communications.unsubscribe.show', $token));
    $this->post(route('communications.unsubscribe.store', $token));

    $this->get(route('communications.unsubscribe.show', $token))->assertInertia(fn (AssertableInertia $page) => $page->where('isUnsubscribed', true));
    expect(MarketingOptOut::query()->sole()->contact_id)->toBe($this->contact->id)
        ->and(Activity::query()->where('type', OptOutOfMarketing::UNSUBSCRIBED)->count())->toBe(1);
});

test('the unsubscribe button of a mail program works without a session', function () {
    $token = ($this->send)()->link_token;

    $this->post(route('communications.unsubscribe.store', $token), ['List-Unsubscribe' => 'One-Click'])->assertOk();

    expect(app(MarketingConsent::class)->allows($this->contact))->toBeFalse();
});

test('a link that is unknown or of an ordinary email leads nowhere', function (Closure $token) {
    $token = $token->call($this);

    $this->get("/m/{$token}")->assertGone();
    $this->post("/m/{$token}");

    expect(MarketingOptOut::query()->count())->toBe(0);
})->with([
    'unknown' => [fn (): string => str_repeat('a', 40)],
    'of an ordinary email' => [fn (): string => (string) ($this->send)('lead_acknowledgement')->link_token],
]);

test('after that no follow-up email is sent, but ordinary emails are', function () {
    app(OptOutOfMarketing::class)->throughMessage(($this->send)());

    expect(($this->send)()->status)->toBe(MessageStatus::Skipped)
        ->and(($this->send)('lead_acknowledgement')->status)->toBe(MessageStatus::Sent);
});

test('an email that waited in the queue is not sent any more', function () {
    Queue::fake([SendCustomerEmail::class]);
    $message = ($this->send)();
    app(OptOutOfMarketing::class)->throughMessage($message);
    Mail::fake();

    (new SendCustomerEmail($message->id))->handle();

    Mail::assertNothingSent();
    expect($message->refresh()->status)->toBe(MessageStatus::Skipped);
});

test('the choice holds for the address, also on another or a new contact', function () {
    app(OptOutOfMarketing::class)->throughMessage(($this->send)());
    $other = Contact::factory()->create(['email' => 'ADA@example.com', 'email_normalized' => 'ada@example.com']);

    expect(($this->send)(deal: Deal::factory()->for($other)->create())->status)->toBe(MessageStatus::Skipped);
});

test('the choice outlives the erasure of the contact, without naming anybody', function () {
    app(OptOutOfMarketing::class)->throughMessage(($this->send)());
    $this->deal->update(['status' => DealStatus::Won]);
    app(EraseContact::class)->handle(userWithRole(DefaultRole::Owner), $this->contact);

    expect(MarketingOptOut::query()->sole()->address_hash)->not->toContain('ada')
        ->and(app(MarketingConsent::class)->allowsAddress(Contact::factory()->create()->id, 'ada@example.com'))->toBeFalse();
});

test('staff who may change the contact switch the emails off and on', function () {
    $address = route('communications.contacts.marketing', $this->contact);

    $this->actingAs(userWithPermissions(['contacts.contact.view.all']))->put($address, ['allowed' => false])->assertForbidden();
    $this->actingAs(User::factory()->create())->put($address, ['allowed' => false])->assertForbidden();
    expect(app(MarketingConsent::class)->allows($this->contact))->toBeTrue();

    $this->actingAs(staffMember(DefaultRole::Admin))->put($address, ['allowed' => false])->assertRedirect();
    expect(app(MarketingConsent::class)->allows($this->contact))->toBeFalse();

    $this->put($address, ['allowed' => true])->assertRedirect();
    expect(app(MarketingConsent::class)->allows($this->contact))->toBeTrue()
        ->and(Activity::query()->where('type', AllowMarketing::SUBSCRIBED)->count())->toBe(1);
});
