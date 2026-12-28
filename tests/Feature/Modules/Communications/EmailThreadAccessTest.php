<?php

use App\Models\User;
use App\Modules\Communications\Actions\ConnectMailbox;
use App\Modules\Communications\Models\Email;
use App\Modules\Communications\Models\EmailThread;
use App\Modules\Communications\Models\Mailbox;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

/*
| Who may read the emails of colleagues (DES-0012): whoever sees the deal or
| the contact, and nobody but its owner when a conversation is private.
*/

beforeEach(function () {
    $this->owner = MoneyFixtures::user(DefaultRole::Agent);
    $this->deal = Deal::factory()->ownedBy($this->owner)->create();
    $this->thread = EmailThread::factory()->create([
        'mailbox_id' => Mailbox::factory()->create(['user_id' => $this->owner->id])->id,
        'context_type' => $this->deal->getMorphClass(),
        'context_id' => $this->deal->id,
    ]);
    $this->thread->contacts()->attach($this->deal->contact_id);
    $this->email = Email::factory()->create([
        'email_thread_id' => $this->thread->id,
        'text' => 'Our secret price',
        'html' => '<script>alert(1)</script><p>Our secret price</p>',
        'bcc' => [['address' => 'boss@example.com', 'name' => null]],
        'attachments' => [['id' => '1.2', 'name' => 'plan.pdf', 'type' => 'application/pdf', 'size' => 10, 'content_id' => null]],
    ]);
});

/**
 * The answers of every address that shows a conversation.
 *
 * @return array<string, int>
 */
function threadAnswers(User $user, EmailThread $thread, Email $email): array
{
    test()->actingAs($user);

    return [
        'thread' => test()->getJson(route('communications.emails.threads.show', $thread))->getStatusCode(),
        'content' => test()->getJson(route('communications.emails.content', $email))->getStatusCode(),
        'attachment' => test()->getJson(route('communications.emails.attachment', ['email' => $email, 'attachment' => '9.9']))->getStatusCode(),
    ];
}

it('shows a conversation to whoever sees its deal or contact', function () {
    $allowed = ['thread' => 200, 'content' => 200, 'attachment' => 404];
    $refused = ['thread' => 403, 'content' => 403, 'attachment' => 403];

    expect(threadAnswers($this->owner, $this->thread, $this->email))->toBe($allowed)
        ->and(threadAnswers(userWithPermissions([Deal::VIEW_PERMISSION.'.all']), $this->thread, $this->email))->toBe($allowed)
        ->and(threadAnswers(userWithPermissions([Contact::VIEW_PERMISSION.'.all']), $this->thread, $this->email))->toBe($allowed)
        ->and(threadAnswers(userWithPermissions([Deal::VIEW_PERMISSION.'.own', Contact::VIEW_PERMISSION.'.own']), $this->thread, $this->email))->toBe($refused);
});

it('shows a private conversation to nobody else, whatever their role', function (DefaultRole $role) {
    $this->actingAs($this->owner)->put(route('communications.emails.threads.private', $this->thread), ['is_private' => true])->assertSessionHasNoErrors();
    $user = MoneyFixtures::user($role);

    expect(threadAnswers($user, $this->thread, $this->email))->toBe(['thread' => 403, 'content' => 403, 'attachment' => 403])
        ->and($this->getJson(route('communications.emails.index', ['target' => Deal::ALIAS, 'id' => $this->deal->id]))->assertOk()->json('threads'))->toBe([])
        ->and($this->get(route('deals.show', $this->deal))->assertOk()->getContent())->not->toContain($this->thread->subject)
        ->and(threadAnswers($this->owner, $this->thread, $this->email)['thread'])->toBe(200)
        ->and(AuditLog::query()->where('event', 'communications.email_thread.privacy_changed')->sole()->actor_id)->toBe($this->owner->id);
})->with(['owner of the business' => DefaultRole::Owner, 'admin' => DefaultRole::Admin]);

it('lets only the owner of the mailbox answer or hide a conversation', function () {
    $this->actingAs(MoneyFixtures::user(DefaultRole::Owner));

    $this->post(route('communications.emails.threads.answer', $this->thread), ['key' => fake()->uuid(), 'to' => 'pat@example.com', 'subject' => 'Re', 'text' => 'Hi'])->assertForbidden();
    $this->put(route('communications.emails.threads.private', $this->thread), ['is_private' => true])->assertForbidden();

    expect($this->thread->refresh()->is_private)->toBeFalse()->and(Email::query()->count())->toBe(1);
});

it('tells only the sender who got a blind copy', function () {
    $bcc = fn (User $user): array => $this->actingAs($user)->getJson(route('communications.emails.threads.show', $this->thread))->json('emails.0.bcc');

    expect($bcc($this->owner))->toHaveCount(1)->and($bcc(MoneyFixtures::user(DefaultRole::Admin)))->toBe([]);
});

it('takes every right from the html of a stranger', function () {
    $policy = $this->actingAs($this->owner)->get(route('communications.emails.content', $this->email))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->headers->get('Content-Security-Policy');

    expect($policy)->toContain("default-src 'none'")->toContain('sandbox')->not->toContain('allow-scripts')->not->toContain('allow-same-origin')->not->toContain('https:');
});

it('moves a conversation only to a deal of the same customer that the user sees', function () {
    $sameCustomer = Deal::factory()->ownedBy($this->owner)->create(['contact_id' => $this->deal->contact_id]);
    $hidden = Deal::factory()->create(['contact_id' => $this->deal->contact_id]);
    $stranger = Deal::factory()->ownedBy($this->owner)->create();
    $move = fn (Deal $deal) => $this->actingAs($this->owner)->put(route('communications.emails.threads.move', $this->thread), ['type' => Deal::ALIAS, 'id' => $deal->id]);

    $move($hidden)->assertForbidden();
    $move($stranger)->assertSessionHasErrors('record');
    expect($this->thread->refresh()->context_id)->toEqual($this->deal->id);

    $move($sameCustomer)->assertSessionHasNoErrors();
    expect($this->thread->refresh()->context_id)->toEqual($sameCustomer->id);
});

it('lists no emails of a record the user may not see', function () {
    $user = userWithPermissions([Deal::VIEW_PERMISSION.'.own', ConnectMailbox::PERMISSION]);
    $address = ['target' => Deal::ALIAS, 'id' => $this->deal->id];

    $this->actingAs($user)->getJson(route('communications.emails.index', $address))->assertForbidden();
    $this->post(route('communications.emails.store', $address), ['key' => fake()->uuid(), 'to' => 'pat@example.com', 'subject' => 'Hi', 'text' => 'Hi'])->assertForbidden();
});
