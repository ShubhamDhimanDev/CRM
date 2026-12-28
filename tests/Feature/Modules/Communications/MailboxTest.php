<?php

use App\Modules\Activities\Models\Activity;
use App\Modules\Communications\Contracts\MailboxFailed;
use App\Modules\Communications\Enums\EmailDirection;
use App\Modules\Communications\Enums\EmailStatus;
use App\Modules\Communications\Events\InboundEmailReceived;
use App\Modules\Communications\Jobs\SendMailboxEmail;
use App\Modules\Communications\Jobs\SyncMailbox;
use App\Modules\Communications\Models\Email;
use App\Modules\Communications\Models\EmailThread;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Feature\Modules\Communications\Fixtures\FakeMailbox;

beforeEach(function () {
    $this->office = salesOffice();
    $this->fake = FakeMailbox::register();
    $this->mailbox = FakeMailbox::mailboxOf($this->office['agent'], 'agent@shop.example');
    $this->contact = Contact::factory()->ownedBy($this->office['agent'], $this->office['sales'])->create(['email' => 'Ada@example.com', 'email_normalized' => 'ada@example.com']);
    $this->travel(1)->minutes();
    $this->sync = fn () => SyncMailbox::dispatchSync($this->mailbox->id);
    $this->write = fn (array $values = []): array => ['key' => (string) Str::uuid(), 'to' => 'ada@example.com', 'subject' => 'Your fence', 'text' => 'Hello Ada', ...$values];
});

test('an email from a contact is kept on their only open deal', function () {
    Event::fake([InboundEmailReceived::class]);
    $deal = Deal::factory()->for($this->contact)->ownedBy($this->office['agent'])->create();
    $this->fake->receive('ada@example.com', ['agent@shop.example'], 'When can you come?');

    ($this->sync)();
    ($this->sync)();

    $email = Email::query()->sole();
    expect($email->direction)->toBe(EmailDirection::Inbound)
        ->and($email->text)->toBe('When can you come?')
        ->and($email->thread->context_id)->toBe($deal->id)
        ->and($email->thread->contacts->modelKeys())->toBe([$this->contact->id])
        ->and(Activity::query()->where('subject_type', $email->getMorphClass())->count())->toBe(1)
        ->and($this->mailbox->refresh()->sync_cursor)->toBe('1');
    Event::assertDispatchedTimes(InboundEmailReceived::class, 1);
});

test('with several open deals the conversation is only with the contact', function () {
    Deal::factory()->count(2)->for($this->contact)->create();
    $this->fake->receive('ada@example.com', ['agent@shop.example']);

    ($this->sync)();

    expect(EmailThread::query()->sole()->context_id)->toBeNull();
});

test('of an email with nobody the CRM knows not even the text is read', function (string $from, array $to) {
    Contact::factory()->create(['email' => $this->office['colleague']->email, 'email_normalized' => mb_strtolower($this->office['colleague']->email)]);
    $this->fake->receive($from === 'colleague' ? $this->office['colleague']->email : $from, $to);

    ($this->sync)();

    expect(Email::query()->count())->toBe(0)->and($this->fake->opened)->toBe([]);
})->with([
    'a stranger' => ['stranger@example.com', ['agent@shop.example']],
    'a colleague who is a contact too' => ['colleague', ['agent@shop.example']],
    'someone whose address differs by an accent' => ['adá@example.com', ['agent@shop.example']],
]);

test('an email of before the mailbox was connected is left out', function () {
    $this->fake->receive('ada@example.com', ['agent@shop.example'], envelope: ['occurredAt' => $this->mailbox->connected_at->subSecond()]);

    ($this->sync)();

    expect(Email::query()->count())->toBe(0);
});

test('an email the user sent elsewhere is kept as sent by them and tells nobody', function () {
    Event::fake([InboundEmailReceived::class]);
    $this->fake->receive('agent@shop.example', ['ada@example.com'], envelope: ['isSent' => true]);

    ($this->sync)();

    expect(Email::query()->sole())->direction->toBe(EmailDirection::Outbound)->sent_by->toBe($this->office['agent']->id);
    Event::assertNotDispatched(InboundEmailReceived::class);
});

test('an email two colleagues got is on the timeline once', function () {
    $other = FakeMailbox::mailboxOf($this->office['colleague'], 'colleague@shop.example');
    Deal::factory()->for($this->contact)->create();
    $this->fake->receive('ada@example.com', ['agent@shop.example', 'colleague@shop.example'], envelope: ['messageId' => '<same@example.com>']);

    ($this->sync)();
    SyncMailbox::dispatchSync($other->id);

    expect(Email::query()->count())->toBe(2)
        ->and(Activity::query()->where('subject_type', (new Email)->getMorphClass())->count())->toBe(1);
});

test('when the service forgot where reading stopped, everything since is looked at again and nothing is kept twice', function () {
    $this->fake->receive('ada@example.com', ['agent@shop.example']);
    ($this->sync)();
    $this->fake->receive('ada@example.com', ['agent@shop.example']);
    $this->fake->forgotCursor = true;

    ($this->sync)();
    ($this->sync)();
    ($this->sync)();

    expect(Email::query()->count())->toBe(2)->and($this->mailbox->refresh()->catch_up_from)->toBeNull();
});

test('a service that asks to wait is left alone for that long', function () {
    $this->fake->failures['changes'] = [new MailboxFailed('Too many requests.', canRetry: true, retryAfter: 300)];
    $this->fake->receive('ada@example.com', ['agent@shop.example']);

    ($this->sync)();
    $this->travel(299)->seconds();
    ($this->sync)();
    expect(Email::query()->count())->toBe(0);

    $this->travel(2)->seconds();
    ($this->sync)();
    expect(Email::query()->count())->toBe(1);
});

test('the mailbox of someone who left, or that is disconnected, is not read', function (Closure $change) {
    $this->fake->receive('ada@example.com', ['agent@shop.example']);
    $change->call($this);

    ($this->sync)();

    expect(Email::query()->count())->toBe(0);
})->with([
    'deactivated' => [fn () => $this->office['agent']->forceFill(['deactivated_at' => now()])->save()],
    'disconnected' => [fn () => $this->mailbox->update(['status' => 'disconnected'])],
    'signed out at the service' => [fn () => $this->fake->isConnected = false],
]);

test('an email is sent once, also after a double click', function () {
    $written = ($this->write)(['text' => 'See https://shop.example/a?b=1&c=2 <b>now</b>']);
    $url = route('communications.emails.store', [Contact::ALIAS, $this->contact->id]);

    $this->actingAs($this->office['agent']);
    $this->post($url, $written)->assertSessionHasNoErrors();
    $this->post($url, $written)->assertSessionHasNoErrors();

    $email = Email::query()->sole();
    expect($this->fake->sent)->toHaveCount(1)
        ->and($this->fake->sent[0]->from->address)->toBe('agent@shop.example')
        ->and($this->fake->sent[0]->html)->toContain('<a href="https://shop.example/a?b=1&amp;c=2">')->toContain('&lt;b&gt;now&lt;/b&gt;')
        ->and($email->status)->toBe(EmailStatus::Sent)
        ->and($email->thread->provider_thread_id)->toBe('sent-thread-1');
});

test('when no answer came it is looked for instead of sent again', function () {
    $this->fake->failures['send'] = [new MailboxFailed('No answer.', isOutcomeUnknown: true)];
    $this->fake->sendsBeforeFailing = true;
    Queue::fake([SendMailboxEmail::class]);
    $this->actingAs($this->office['agent'])->post(route('communications.emails.store', [Contact::ALIAS, $this->contact->id]), ($this->write)())->assertSessionHasNoErrors();
    $email = Email::query()->sole();
    $run = fn () => app()->call([(new SendMailboxEmail($email->id))->withFakeQueueInteractions(), 'handle']);

    $run();
    expect($email->refresh()->status)->toBe(EmailStatus::Queued)->and($email->attempted_at)->not->toBeNull();

    $run();
    expect($email->refresh()->status)->toBe(EmailStatus::Sent)->and($this->fake->sent)->toHaveCount(1);
});

test('an email the service refuses is marked as failed on the timeline', function () {
    $this->fake->failures['send'] = [new MailboxFailed('The address does not exist.')];

    rescue(fn () => $this->actingAs($this->office['agent'])->post(route('communications.emails.store', [Contact::ALIAS, $this->contact->id]), ($this->write)()), report: false);

    expect(Email::query()->sole())->status->toBe(EmailStatus::Failed)->error->toBe('The address does not exist.');
});

test('the own email read back from the mailbox is not kept twice', function () {
    $written = ($this->write)();
    $this->actingAs($this->office['agent'])->post(route('communications.emails.store', [Contact::ALIAS, $this->contact->id]), $written);
    $this->fake->receive('agent@shop.example', ['ada@example.com'], 'Hello Ada', ['id' => 'mail-1', 'threadId' => 'sent-thread-1', 'isSent' => true, 'reference' => $written['key']]);

    ($this->sync)();

    expect(Email::query()->sole())->provider_message_id->toBe('mail-1')->reply_headers->not->toBeNull();
});

test('an answer stays in its conversation', function () {
    $this->fake->receive('ada@example.com', ['agent@shop.example'], envelope: ['threadId' => 'thread-1', 'messageId' => '<one@example.com>', 'references' => '<zero@example.com>']);
    ($this->sync)();
    $thread = EmailThread::query()->sole();

    $this->actingAs($this->office['agent'])->post(route('communications.emails.threads.answer', $thread), ($this->write)(['subject' => null]))->assertSessionHasNoErrors();

    expect($this->fake->sent[0])->threadId->toBe('thread-1')->subject->toBe('Re: Question')->inReplyTo->toBe('<one@example.com>')->references->toBe(['<zero@example.com>', '<one@example.com>'])
        ->and(EmailThread::query()->count())->toBe(1);
});

test('without a working mailbox nothing is sent another way', function () {
    $this->actingAs($this->office['colleague'])->post(route('communications.emails.store', [Contact::ALIAS, $this->contact->id]), ($this->write)())->assertForbidden();
    $this->actingAs($this->office['manager'])->post(route('communications.emails.store', [Contact::ALIAS, $this->contact->id]), ($this->write)())->assertSessionHasErrors('mailbox');

    expect(Email::query()->count())->toBe(0);
});

test('making a conversation private takes its words off the timeline of others', function () {
    $deal = Deal::factory()->for($this->contact)->ownedBy($this->office['agent'], $this->office['sales'])->create();
    $this->fake->receive('ada@example.com', ['agent@shop.example'], envelope: ['subject' => 'My divorce']);
    ($this->sync)();
    $timeline = fn (): string => (string) $this->actingAs($this->office['manager'])->getJson(route('activities.timeline.index', [Deal::ALIAS, $deal->id]))->assertOk()->content();
    expect($timeline())->toContain('My divorce');

    $this->actingAs($this->office['agent'])->put(route('communications.emails.threads.private', EmailThread::query()->sole()), ['is_private' => true])->assertSessionHasNoErrors();

    expect($timeline())->not->toContain('My divorce');
});
