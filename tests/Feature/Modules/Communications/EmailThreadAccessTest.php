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

it('lists no emails of a record the user may not see', function () {
    $user = userWithPermissions([Deal::VIEW_PERMISSION.'.own', ConnectMailbox::PERMISSION]);
    $address = ['target' => Deal::ALIAS, 'id' => $this->deal->id];

    $this->actingAs($user)->getJson(route('communications.emails.index', $address))->assertForbidden();
    $this->post(route('communications.emails.store', $address), ['key' => fake()->uuid(), 'to' => 'pat@example.com', 'subject' => 'Hi', 'text' => 'Hi'])->assertForbidden();
});
