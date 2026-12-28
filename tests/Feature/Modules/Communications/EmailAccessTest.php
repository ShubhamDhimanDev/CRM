<?php

use App\Modules\Communications\Models\Email;
use App\Modules\Communications\Models\EmailThread;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use Illuminate\Support\Str;
use Tests\Feature\Modules\Communications\Fixtures\FakeMailbox;

beforeEach(function () {
    $this->office = salesOffice();
    FakeMailbox::register();
    $this->contact = Contact::factory()->ownedBy($this->office['agent'], $this->office['sales'])->create();
    $this->deal = Deal::factory()->for($this->contact)->ownedBy($this->office['agent'], $this->office['sales'])->create();
    $this->thread = EmailThread::factory()->create([
        'mailbox_id' => FakeMailbox::mailboxOf($this->office['agent'], 'agent@shop.example')->id,
        'context_type' => Deal::ALIAS,
        'context_id' => $this->deal->id,
    ]);
    $this->thread->contacts()->attach($this->contact->id);
    $this->email = Email::factory()->create([
        'email_thread_id' => $this->thread->id, 'text' => 'The gate code is 1234', 'html' => '<p>Hi</p><script>alert(1)</script>',
        'bcc' => [['address' => 'hidden@example.com', 'name' => null]],
    ]);
});

dataset('who reads the emails of an agent\'s deal', [
    'the agent' => ['agent', 200],
    'their manager' => ['manager', 200],
    'an admin' => ['admin', 200],
    'accounts, who sees all deals' => ['accounts', 200],
    'a colleague' => ['colleague', 403],
    'another team' => ['outsider', 403],
    'a field technician' => ['technician', 403],
]);

test('a conversation is read by those who see its deal or contact', function (string $user, int $status) {
    $this->actingAs($this->office[$user]);

    $this->getJson(route('communications.emails.index', [Deal::ALIAS, $this->deal->id]))->assertStatus($status);
    $this->getJson(route('communications.emails.index', [Contact::ALIAS, $this->contact->id]))->assertStatus($status);
    $this->getJson(route('communications.emails.threads.show', $this->thread))->assertStatus($status);
    $this->get(route('communications.emails.content', $this->email))->assertStatus($status);
})->with('who reads the emails of an agent\'s deal');

test('a private conversation is read by the owner of the mailbox only', function (string $user, bool $isOwner) {
    $this->thread->update(['is_private' => true]);
    $this->actingAs($this->office[$user]);
    $status = $isOwner ? 200 : 403;

    $this->getJson(route('communications.emails.threads.show', $this->thread))->assertStatus($status);
    $this->get(route('communications.emails.content', $this->email))->assertStatus($status);
    $this->put(route('communications.emails.threads.private', $this->thread), ['is_private' => false])->assertStatus($isOwner ? 302 : 403);
    expect($this->thread->refresh()->is_private)->toBe(! $isOwner);

    $this->thread->update(['is_private' => true]);
    expect($this->getJson(route('communications.emails.index', [Deal::ALIAS, $this->deal->id]))->assertOk()->json('threads'))->toHaveCount($isOwner ? 1 : 0);
})->with([['agent', true], ['manager', false], ['admin', false], ['accounts', false]]);

test('only the owner of the mailbox answers, hides it or sees who got a blind copy', function () {
    $this->actingAs($this->office['admin']);
    $this->post(route('communications.emails.threads.answer', $this->thread), ['key' => (string) Str::uuid(), 'to' => 'ada@example.com', 'text' => 'Hi'])->assertForbidden();
    $this->put(route('communications.emails.threads.private', $this->thread), ['is_private' => true])->assertForbidden();
    expect($this->getJson(route('communications.emails.threads.show', $this->thread))->json('emails.0.bcc'))->toBe([]);

    $this->actingAs($this->office['agent']);
    expect($this->getJson(route('communications.emails.threads.show', $this->thread))->json('emails.0.bcc.0.address'))->toBe('hidden@example.com');
});

test('a conversation moves only to a deal of its contacts that the user sees', function () {
    $own = Deal::factory()->for($this->contact)->ownedBy($this->office['agent'], $this->office['sales'])->create();
    $hidden = Deal::factory()->for($this->contact)->ownedBy($this->office['outsider'], $this->office['service'])->create();
    $stranger = Deal::factory()->ownedBy($this->office['agent'], $this->office['sales'])->create();
    $move = fn (Deal $deal) => $this->put(route('communications.emails.threads.move', $this->thread), ['type' => Deal::ALIAS, 'id' => $deal->id]);

    $this->actingAs($this->office['agent']);
    $move($hidden)->assertForbidden();
    $move($stranger)->assertSessionHasErrors('record');
    expect($this->thread->refresh()->context_id)->toBe($this->deal->id);
    $move($own)->assertSessionHasNoErrors();
    expect($this->thread->refresh()->context_id)->toBe($own->id);
});

test('the formatted email cannot run scripts', function () {
    $response = $this->actingAs($this->office['agent'])->get(route('communications.emails.content', $this->email))->assertOk();

    $policy = (string) $response->headers->get('Content-Security-Policy');
    expect($policy)->toContain('sandbox')->toContain("default-src 'none'")->not->toContain('allow-scripts')->not->toContain('script-src');
});

test('roles that do not write to customers cannot, though they read', function (string $user) {
    $this->actingAs($this->office[$user])
        ->post(route('communications.emails.store', [Contact::ALIAS, $this->contact->id]), ['key' => (string) Str::uuid(), 'to' => 'ada@example.com', 'subject' => 'Hi', 'text' => 'Hi'])
        ->assertForbidden();
    $this->get(route('communications.mailbox.show'))->assertForbidden();
})->with(['accounts', 'technician']);
