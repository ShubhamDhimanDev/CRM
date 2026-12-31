<?php

use App\Models\User;
use App\Modules\Communications\Enums\ChatMessageKind;
use App\Modules\Communications\Enums\ChatMessageStatus;
use App\Modules\Communications\Jobs\SendChatMessage;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\ChatMessage;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Integrations\Actions\CheckConnection;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Models\IntegrationApp;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Models\WebhookCall;
use App\Modules\Leads\Models\ChannelRule;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

/*
| Facebook Messenger as Meta sends and answers it (#15, DES-0041), signed with
| the app secret of the connection. Nothing is sent to Meta.
*/

beforeEach(function () {
    MoneyFixtures::business();
    Http::preventStrayRequests();
    Storage::fake('local');
    Pipeline::factory()->default()->withStages()->create();
    $this->connection = IntegrationConnection::factory()->forProvider('messenger')
        ->withCredentials(['access_token' => 'token-1', 'app_secret' => 'app-secret', 'webhook_verify_token' => 'made-up'])
        ->create(['settings' => ['page_id' => '1001']]);
});

function metaKnowsAda(): void
{
    Http::fake([
        'graph.facebook.com/*/2002?*' => Http::response(['first_name' => 'Ada', 'last_name' => 'Lovelace', 'id' => '2002']),
        'graph.facebook.com/*/messages*' => Http::response(['recipient_id' => '2002', 'message_id' => 'm_out']),
        'scontent.fbcdn.net/*' => Http::response(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==')),
    ]);
}

/**
 * @param  array<string, mixed>  $event
 */
function messengerSends(array $event, string $secret = 'app-secret', string $pageId = '1001', string $address = 'messenger'): TestResponse
{
    $payload = json_encode(['object' => 'page', 'entry' => [['id' => $pageId, 'time' => 1, 'messaging' => [[
        'sender' => ['id' => '2002'],
        'recipient' => ['id' => $pageId],
        'timestamp' => now()->getTimestampMs(),
        ...$event,
    ]]]]]);

    return test()->call('POST', route('integrations.webhooks.store', $address), server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $payload, $secret),
    ], content: $payload);
}

/**
 * @param  array<string, mixed>  $message
 */
function writesInMessenger(string $id, array $message = ['text' => 'Do you fit tyres?']): TestResponse
{
    return messengerSends(['message' => ['mid' => $id, ...$message]]);
}

function answerInMessenger(User $user, Chat $chat, string $text): TestResponse
{
    return test()->actingAs($user)->post(route('communications.chats.reply', $chat), ['key' => fake()->uuid(), 'text' => $text]);
}

it('makes a contact, a chat and a lead of a first message, once', function () {
    metaKnowsAda();

    writesInMessenger('m_1')->assertSuccessful();
    writesInMessenger('m_1')->assertSuccessful();
    writesInMessenger('m_2', ['text' => 'Hello?']);

    expect(Contact::query()->sole())->display_name->toBe('Ada Lovelace')->phone->toBeNull()
        ->and(Chat::query()->sole())->channel->toBe('messenger')->customer_id->toBe('2002')->unread_count->toBe(2)
        ->and(LeadAttribution::query()->sole()->source)->key->toBe('messenger')->name->toBe('Messenger')
        ->and(Deal::query()->count())->toBe(1);
    // The name is asked for once.
    Http::assertSentCount(1);
});

it('takes in a customer whose name Meta does not give', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['code' => 100]], 400)]);

    writesInMessenger('m_1');

    expect(Contact::query()->sole()->display_name)->toBe('Unknown customer')->and(Deal::query()->count())->toBe(1);
});

it('names the ad a chat came from, and counts it as a social ad', function (array $event) {
    metaKnowsAda();
    ChannelRule::factory()->create(['conditions' => ['utm_medium' => ['paid_social']], 'channel' => 'paid_social']);

    messengerSends($event);

    expect(LeadAttribution::query()->sole())->ad_id->toBe('120')->ad_name->toBe('Winter tyres')->channel->toBe('paid_social');
})->with(function () {
    $referral = ['source' => 'ADS', 'type' => 'OPEN_THREAD', 'ad_id' => '120', 'ads_context_data' => ['ad_title' => 'Winter tyres']];

    return [
        'a message' => [['message' => ['mid' => 'm_1', 'text' => 'Hi', 'referral' => $referral]]],
        'a button' => [['postback' => ['mid' => 'm_1', 'title' => 'Get started', 'payload' => 'x', 'referral' => $referral]]],
    ];
});

it('takes messages at the address of Meta too, when one app does both', function () {
    metaKnowsAda();
    $app = new IntegrationApp(['provider' => 'meta', 'settings' => ['app_id' => '5']]);
    $app->forceFill(['credentials' => ['app_secret' => 'app-secret', 'webhook_verify_token' => 'x']])->save();

    messengerSends(['message' => ['mid' => 'm_1', 'text' => 'Hi']], address: 'meta')->assertSuccessful();

    expect(ChatMessage::query()->sole()->text)->toBe('Hi')->and(Deal::query()->count())->toBe(1);
});

it('refuses what Meta did not sign, and leaves out other pages and what the page wrote', function () {
    messengerSends(['message' => ['mid' => 'm_1', 'text' => 'Hi']], secret: 'guessed')->assertClientError();
    messengerSends(['message' => ['mid' => 'm_1', 'text' => 'Hi']], pageId: '999')->assertSuccessful();
    messengerSends(['message' => ['mid' => 'm_1', 'text' => 'Hi', 'is_echo' => true]])->assertSuccessful();

    expect(WebhookCall::query()->count())->toBe(0)->and(Chat::query()->count())->toBe(0);
});

it('answers the question Meta asks when the address is entered', function (string $token, int $status) {
    $this->get(route('integrations.webhooks.store', ['provider' => 'messenger', 'hub.mode' => 'subscribe', 'hub.verify_token' => $token, 'hub.challenge' => '4711']))->assertStatus($status);
})->with(['the right token' => ['made-up', 200], 'a guessed one' => ['guess', 403]]);

it('keeps every photo of a message, and only from Meta', function () {
    metaKnowsAda();
    $photo = fn (string $url): array => ['type' => 'image', 'payload' => ['url' => $url]];

    writesInMessenger('m_1', ['text' => 'These', 'attachments' => [
        $photo('https://scontent.fbcdn.net/a.png?sig=1'),
        $photo('https://scontent.fbcdn.net/b.png?sig=2'),
        $photo('https://fbcdn.net.evil.example/c.png'),
    ]]);

    $messages = ChatMessage::query()->orderBy('id')->get();
    expect($messages->pluck('kind')->unique()->all())->toBe([ChatMessageKind::Image])
        ->and($messages->pluck('text')->all())->toBe(['These', null, null])
        ->and($messages[0]->file)->toHaveKey('path')->toMatchArray(['type' => 'image/png'])
        ->and($messages[1]->file)->toHaveKey('path')
        ->and($messages[2]->file)->toBeNull();
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'evil.example'));
    // The token of the page does not go along.
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'fbcdn.net') && $request->hasHeader('Authorization'));
});

it('sends an answer, and follows how far the customer read', function () {
    metaKnowsAda();
    writesInMessenger('m_1');
    $chat = Chat::query()->sole();

    answerInMessenger(MoneyFixtures::user(DefaultRole::Admin), $chat, 'Yes, tomorrow.')->assertSessionHasNoErrors();
    $message = ChatMessage::query()->where('direction', 'outbound')->sole();

    expect($message)->status->toBe(ChatMessageStatus::Sent)->provider_message_id->toBe('m_out');
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://graph.facebook.com/v27.0/1001/messages')
        && $request->hasHeader('Authorization', 'Bearer token-1')
        && $request['recipient'] === ['id' => '2002']
        && $request['message'] === ['text' => 'Yes, tomorrow.']);

    messengerSends(['read' => ['watermark' => now()->subMinute()->getTimestampMs()]]);
    expect($message->refresh()->status)->toBe(ChatMessageStatus::Sent);

    messengerSends(['read' => ['watermark' => now()->addSecond()->getTimestampMs()]]);
    messengerSends(['delivery' => ['watermark' => now()->addSecond()->getTimestampMs()]]);
    expect($message->refresh()->status)->toBe(ChatMessageStatus::Read);
});

it('takes no answer after 24 hours, or one that is too long', function () {
    $user = MoneyFixtures::user(DefaultRole::Admin);
    $chat = fn (): array => ['channel' => 'messenger', 'account_id' => '1001', 'customer_id' => fake()->unique()->numerify('#########'), 'phone' => null];

    answerInMessenger($user, Chat::factory()->outsideWindow()->create($chat()), 'Hi')->assertSessionHasErrors(['text' => 'The customer last wrote more than 24 hours ago. Messenger takes no answer until they write again.']);
    answerInMessenger($user, Chat::factory()->create($chat()), str_repeat('a', 2001))->assertSessionHasErrors('text');

    expect(ChatMessage::query()->count())->toBe(0);
});

it('does not send a message again when Meta gave no clear answer', function () {
    Http::fake(fn () => throw new ConnectionException('timeout'));
    $chat = Chat::factory()->create(['channel' => 'messenger', 'account_id' => '1001', 'customer_id' => '2002', 'phone' => null]);
    $message = ChatMessage::factory()->outbound(ChatMessageStatus::Queued)->create(['chat_id' => $chat->id]);

    SendChatMessage::dispatchSync($message->id);

    expect($message->refresh())->status->toBe(ChatMessageStatus::Failed)->error->toContain('not known');
});

it('checks that the page sends its messages', function (array $answer, int $status, ConnectionStatus $result) {
    Http::fake(['graph.facebook.com/*/1001/subscribed_apps*' => Http::response($answer, $status)]);

    app(CheckConnection::class)->handle($this->connection);

    expect($this->connection->refresh()->status)->toBe($result);
})->with([
    'it does' => [['data' => [['id' => '5', 'subscribed_fields' => ['leadgen', 'messages']]]], 200, ConnectionStatus::Active],
    'only leads' => [['data' => [['id' => '5', 'subscribed_fields' => ['leadgen']]]], 200, ConnectionStatus::Error],
    'a token that expired' => [['error' => ['code' => 190]], 401, ConnectionStatus::Revoked],
]);
