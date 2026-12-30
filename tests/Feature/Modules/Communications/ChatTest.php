<?php

use App\Modules\Communications\Automation\CustomerHasNotAnswered;
use App\Modules\Communications\Enums\ChatMessageStatus;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\ChatMessage;
use App\Modules\Contacts\Actions\EraseContact;
use App\Modules\Contacts\Actions\MergeContacts;
use App\Modules\Contacts\Data\MergeChoices;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

/*
| The Chats page (DES-0036, #11): who sees which chat, and keeping order.
*/

beforeEach(function () {
    MoneyFixtures::business();
    $this->agent = MoneyFixtures::user(DefaultRole::Agent);
    $this->admin = MoneyFixtures::user(DefaultRole::Admin);
    $this->own = Chat::factory()->create(['contact_id' => Deal::factory()->ownedBy($this->agent)->create()->contact_id]);
    $this->other = Chat::factory()->create();
    $this->message = ChatMessage::factory()->create(['chat_id' => $this->own->id, 'text' => 'My tyre is flat']);
});

/**
 * @return list<int>
 */
function listedChats(array $query = []): array
{
    $ids = [];
    test()->get(route('communications.chats.index', $query))->assertOk()->assertInertia(function (AssertableInertia $page) use (&$ids): void {
        $ids = array_column($page->toArray()['props']['list']['chats'], 'id');
    });
    sort($ids);

    return $ids;
}

it('lists and opens the chats of the contacts a user can see', function () {
    $this->actingAs($this->agent);

    expect(listedChats())->toBe([$this->own->id]);
    $this->get(route('communications.chats.show', $this->own))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('communications/chats')->where('chat.messages.0.text', 'My tyre is flat'));
    $this->get(route('communications.chats.show', $this->other))->assertForbidden();

    $this->actingAs($this->admin);
    expect(listedChats())->toBe([$this->own->id, $this->other->id]);
});

it('refuses every action on a chat of a contact the user cannot see', function (string $method, string $route, array $data) {
    $this->actingAs($this->agent)->{$method}(route($route, $this->other), $data)->assertForbidden();
})->with([
    ['get', 'communications.chats.templates', []],
    ['post', 'communications.chats.reply', ['key' => 'ee7f5f0a-5c6e-4a4e-9a3c-0c8a8a0b1f11', 'text' => 'Hi']],
    ['put', 'communications.chats.read', ['last_message_id' => 1]],
    ['put', 'communications.chats.done', ['is_done' => true]],
]);

it('is closed to users without the permission', function () {
    $user = userWithPermissions([Contact::VIEW_PERMISSION.'.all']);

    $this->actingAs($user)->get(route('communications.chats.index'))->assertForbidden();
    $this->get(route('communications.chats.show', $this->own))->assertForbidden();
    expect($this->get(route('contacts.show', $this->own->contact_id))->assertOk()->getContent())->not->toContain('communications\/chats');
});

it('filters the chats and finds them by the customer', function () {
    $done = Chat::factory()->done()->create(['contact_id' => Contact::factory()->create(['email' => 'zelda@example.com', 'email_normalized' => 'zelda@example.com'])->id]);
    $this->own->update(['unread_count' => 0]);
    $this->actingAs($this->admin);

    expect(listedChats())->toBe([$this->own->id, $this->other->id])
        ->and(listedChats(['filter' => 'unread']))->toBe([$this->other->id])
        ->and(listedChats(['filter' => 'done']))->toBe([$done->id])
        ->and(listedChats(['filter' => 'done', 'search' => 'zelda@']))->toBe([$done->id])
        ->and(listedChats(['search' => 'zelda@']))->toBe([]);
});

it('leaves a chat unread when another message came in since', function () {
    $this->actingAs($this->agent);
    $newer = ChatMessage::factory()->create(['chat_id' => $this->own->id]);

    $this->put(route('communications.chats.read', $this->own), ['last_message_id' => $this->message->id]);
    expect($this->own->refresh()->unread_count)->toBe(1);

    $this->put(route('communications.chats.read', $this->own), ['last_message_id' => $newer->id]);
    expect($this->own->refresh()->unread_count)->toBe(0);
});

it('marks a chat as done and opens it again', function () {
    $this->actingAs($this->agent)->put(route('communications.chats.done', $this->own), ['is_done' => true]);
    expect($this->own->refresh())->done_at->not->toBeNull()->unread_count->toBe(0);

    $this->put(route('communications.chats.done', $this->own), ['is_done' => false]);
    expect($this->own->refresh()->done_at)->toBeNull();
});

it('shows the chats on the page of the contact and of the deal', function () {
    $deal = Deal::query()->where('contact_id', $this->own->contact_id)->sole();
    $this->actingAs($this->agent);

    foreach ([route('contacts.show', $this->own->contact_id), route('deals.show', $deal)] as $page) {
        $this->get($page)->assertOk()->assertInertia(fn (AssertableInertia $inertia) => expect(json_encode($inertia->toArray()['props']))->toContain('communications\/chats'));
    }
});

it('erases the chats of a contact with their files, but not while an answer is being sent', function () {
    Storage::fake('local');
    Storage::disk('local')->put('chats/1/a', 'photo');
    $this->message->update(['file' => ['id' => '1', 'name' => null, 'type' => 'image/jpeg', 'path' => 'chats/1/a']]);
    $answer = ChatMessage::factory()->outbound(ChatMessageStatus::Queued)->create(['chat_id' => $this->other->id]);

    Deal::query()->update(['status' => 'lost', 'closed_at' => now(), 'lost_at' => now()]);

    app(EraseContact::class)->handle($this->admin, $this->own->contact);
    expect(fn () => app(EraseContact::class)->handle($this->admin, $this->other->contact))->toThrow(Exception::class)
        ->and(ChatMessage::query()->pluck('id')->all())->toBe([$answer->id])
        ->and(Chat::query()->pluck('id')->all())->toBe([$this->other->id]);
    Storage::disk('local')->assertMissing('chats/1/a');
});

it('gives the chats of a merged contact to the survivor, and keeps a contact with chats from being deleted', function () {
    $survivor = Contact::factory()->create();

    app(MergeContacts::class)->handle($this->admin, $survivor, $this->own->contact, new MergeChoices);
    $this->actingAs($this->admin)->delete(route('contacts.destroy', $this->other->contact_id));

    expect($this->own->refresh()->contact_id)->toBe($survivor->id)
        ->and($this->other->contact()->first()?->trashed())->toBeFalse();
});

it('counts a chat message as an answer of the customer', function () {
    $condition = app(CustomerHasNotAnswered::class);
    $since = fn (string $moment): array => ['occurred_at' => now()->modify($moment)->toIso8601String()];

    expect($condition->passes($this->own->contact, [], $since('-1 hour')))->toBeFalse()
        ->and($condition->passes($this->own->contact, [], $since('+1 hour')))->toBeTrue();
});
