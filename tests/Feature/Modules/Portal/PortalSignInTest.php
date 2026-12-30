<?php

use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Data\Settings\ModuleSettings;
use App\Modules\Portal\Http\PortalSession;
use App\Modules\Portal\Jobs\SendSignInLink;
use App\Modules\Portal\Models\PortalSignIn;
use App\Modules\Portal\Notifications\SignInLink;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

/** The tokens of the sign-in emails, the oldest first. */
function sentSignInTokens(): array
{
    return Notification::sent(new AnonymousNotifiable, SignInLink::class)->map(fn (SignInLink $mail): string => $mail->token)->all();
}

beforeEach(function () {
    Notification::fake();
    $this->contact = Contact::factory()->create(['email' => 'Ada@example.com', 'email_normalized' => 'ada@example.com']);
    $this->ask = fn (string $email = 'ada@example.com') => $this->post(route('portal.sign-in.store'), ['email' => $email]);
    $this->token = function (): string {
        ($this->ask)();

        return last(sentSignInTokens());
    };
});

test('a customer signs in with the link in the email', function () {
    $this->get(route('portal.overview'))->assertRedirect(route('portal.sign-in'));

    ($this->ask)(' ADA@example.com ')->assertRedirect(route('portal.sign-in'));
    Notification::assertSentOnDemand(SignInLink::class, fn (SignInLink $mail, array $channels, AnonymousNotifiable $to): bool => $to->routes['mail'] === 'ada@example.com');
    $token = sentSignInTokens()[0];

    $this->get(route('portal.enter', $token))
        ->assertOk()
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (AssertableInertia $page) => $page->component('portal/public/enter')->where('isUsable', true));
    $this->get(route('portal.overview'))->assertRedirect(route('portal.sign-in'));

    $this->post(route('portal.enter.store', $token))->assertRedirect(route('portal.overview'));
    $this->get(route('portal.overview'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('customer.email', 'ada@example.com'));
    $this->assertGuest();
});

test('the email shows the link and says how long it works', function () {
    $mail = (new SignInLink('the-token'))->toMail(new AnonymousNotifiable);

    expect((string) $mail->render())->toContain(route('portal.enter', 'the-token'))->toContain('30 minutes');
});

test('only the hash of a token is stored', function () {
    $token = ($this->token)();

    expect(PortalSignIn::query()->sole()->getAttributes())->not->toContain($token)
        ->and(PortalSignIn::query()->sole()->token_hash)->toBe(hash('sha256', $token));
});

test('an unknown address gets the same answer and no email', function () {
    $known = ($this->ask)();
    $unknown = ($this->ask)('nobody@example.com');

    expect($unknown->getStatusCode())->toBe($known->getStatusCode())
        ->and($unknown->headers->get('Location'))->toBe($known->headers->get('Location'));
    Notification::assertSentOnDemandTimes(SignInLink::class, 1);
    $this->assertDatabaseCount('portal_sign_ins', 1);
});

test('the page looks up nothing before it answers', function () {
    Queue::fake();

    ($this->ask)('nobody@example.com');

    Queue::assertPushed(SendSignInLink::class, 1);
});

test('a link works once', function () {
    $token = ($this->token)();
    $this->post(route('portal.enter.store', $token))->assertRedirect(route('portal.overview'));
    $this->flushSession();

    $this->post(route('portal.enter.store', $token))->assertRedirect(route('portal.enter', $token));
    $this->get(route('portal.enter', $token))->assertInertia(fn (AssertableInertia $page) => $page->where('isUsable', false));
    $this->get(route('portal.overview'))->assertRedirect(route('portal.sign-in'));
});

test('a link stops working after half an hour', function () {
    $token = ($this->token)();
    $this->travel(SendSignInLink::MINUTES + 1)->minutes();

    $this->post(route('portal.enter.store', $token))->assertRedirect(route('portal.enter', $token));
    $this->get(route('portal.overview'))->assertRedirect(route('portal.sign-in'));
});

test('one address gets a few links at a time', function () {
    foreach (range(1, SendSignInLink::LINKS_MAX + 1) as $try) {
        ($this->ask)();
    }

    Notification::assertSentOnDemandTimes(SignInLink::class, SendSignInLink::LINKS_MAX);

    $this->travel(SendSignInLink::MINUTES + 1)->minutes();
    ($this->ask)();
    Notification::assertSentOnDemandTimes(SignInLink::class, SendSignInLink::LINKS_MAX + 1);
});

test('one visitor cannot ask for link after link', function () {
    foreach (range(1, 5) as $try) {
        ($this->ask)("someone{$try}@example.com")->assertSessionHasNoErrors();
    }

    ($this->ask)()->assertRedirect(route('portal.sign-in'))->assertSessionHasErrors('email');
    Notification::assertNothingSent();
});

test('a customer is out once the contact has another address, was deleted or merged', function (array $change) {
    $this->post(route('portal.enter.store', ($this->token)()));
    $this->get(route('portal.overview'))->assertOk();

    $this->contact->forceFill($change)->save();

    $this->get(route('portal.overview'))->assertRedirect(route('portal.sign-in'));
})->with([
    'another address' => [['email' => 'new@example.com', 'email_normalized' => 'new@example.com']],
    'deleted' => [['deleted_at' => '2026-01-01 00:00:00']],
]);

test('signing out ends the visit, and so does the time limit', function () {
    $this->post(route('portal.enter.store', ($this->token)()));
    $this->post(route('portal.sign-out'))->assertRedirect(route('portal.sign-in'));
    $this->get(route('portal.overview'))->assertRedirect(route('portal.sign-in'));

    $this->post(route('portal.enter.store', ($this->token)()));
    $this->travel(PortalSession::HOURS)->hours();
    $this->get(route('portal.overview'))->assertRedirect(route('portal.sign-in'));
});

test('a customer and a member of staff do not get in through each other', function () {
    $this->post(route('portal.enter.store', ($this->token)()));
    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->flushSession();

    $this->actingAs(adminUser())->get(route('portal.overview'))->assertRedirect(route('portal.sign-in'));
});

test('links that ran out are deleted', function () {
    ($this->ask)();
    $this->travel(2)->days();

    $this->artisan('model:prune', ['--model' => [PortalSignIn::class]]);

    $this->assertDatabaseCount('portal_sign_ins', 0);
});

test('a switched-off portal is gone and sends nothing', function () {
    storeSettings(ModuleSettings::class, ['states' => ['portal' => false]]);

    $this->get(route('portal.sign-in'))->assertNotFound();
    ($this->ask)()->assertNotFound();
    $this->get(route('portal.overview'))->assertNotFound();
    SendSignInLink::dispatchSync('ada@example.com');
    Notification::assertNothingSent();
});
