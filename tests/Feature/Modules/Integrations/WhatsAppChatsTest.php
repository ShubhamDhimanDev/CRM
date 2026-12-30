<?php

use App\Models\User;
use App\Modules\Activities\Models\Activity;
use App\Modules\Communications\Actions\ChatTimeline;
use App\Modules\Communications\Enums\ChatMessageKind;
use App\Modules\Communications\Enums\ChatMessageStatus;
use App\Modules\Communications\Jobs\SendChatMessage;
use App\Modules\Communications\Listeners\NotifyChatMessage;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\ChatMessage;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Integrations\Actions\CheckConnection;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Enums\WebhookStatus;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Models\WebhookCall;
use App\Modules\Leads\Data\Settings\LeadCaptureSettings;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

/*
| WhatsApp as Meta sends and answers it (#11, DES-0036), signed with the app
| secret of the connection. Nothing is sent to Meta.
*/

beforeEach(function () {
    MoneyFixtures::business();
    Http::preventStrayRequests();
    Storage::fake('local');
    Pipeline::factory()->default()->withStages()->create();
    $this->connection = IntegrationConnection::factory()->forProvider('whatsapp')
        ->withCredentials(['access_token' => 'token-1', 'app_secret' => 'app-secret', 'webhook_verify_token' => 'made-up'])
        ->create(['settings' => ['phone_number_id' => '106540352242922', 'business_account_id' => '102290129340398']]);
});

/**
 * @param  array<string, mixed>  $value
 */
function whatsAppSends(array $value, string $secret = 'app-secret', string $numberId = '106540352242922'): TestResponse
{
    $payload = json_encode(['object' => 'whatsapp_business_account', 'entry' => [[
        'id' => '102290129340398',
        'changes' => [['field' => 'messages', 'value' => [
            'messaging_product' => 'whatsapp',
            'metadata' => ['display_phone_number' => '15550783881', 'phone_number_id' => $numberId],
            ...$value,
        ]]],
    ]]]);

    return test()->call('POST', route('integrations.webhooks.store', 'whatsapp'), server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $payload, $secret),
    ], content: $payload);
}

/**
 * A message of Ada, who has both a number and an id unless `$message` says
 * otherwise.
 *
 * @param  array<string, mixed>  $message
 */
function adaWrites(string $id, array $message = [], string $name = 'Ada Lovelace'): TestResponse
{
    $message = array_filter([
        'from' => '61412345678',
        'from_user_id' => 'AU.1',
        'id' => $id,
        'timestamp' => (string) now()->timestamp,
        'type' => 'text',
        'text' => ['body' => 'Do you fit tyres?'],
        ...$message,
    ]);

    return whatsAppSends([
        'contacts' => [array_filter(['profile' => ['name' => $name], 'wa_id' => $message['from'] ?? null, 'user_id' => $message['from_user_id'] ?? null])],
        'messages' => [$message],
    ]);
}

/**
 * @param  array<string, mixed>  $status
 */
function whatsAppReports(ChatMessage $message, string $status, array $more = []): TestResponse
{
    return whatsAppSends(['statuses' => [[
        'id' => $message->provider_message_id ?? 'wamid.unknown',
        'status' => $status,
        'timestamp' => (string) now()->timestamp,
        'biz_opaque_callback_data' => "chat-message-{$message->id}",
        ...$more,
    ]]]);
}

function answer(User $user, Chat $chat, array $data): TestResponse
{
    return test()->actingAs($user)->post(route('communications.chats.reply', $chat), ['key' => fake()->uuid(), ...$data]);
}

it('makes a contact, a chat and a lead of a first message, once', function () {
    adaWrites('wamid.1')->assertSuccessful();
    adaWrites('wamid.1')->assertSuccessful();

    $chat = Chat::query()->sole();
    $deal = Deal::query()->sole();

    expect(Contact::query()->sole())->display_name->toBe('Ada Lovelace')->phone_e164->toBe('+61412345678')
        ->and($chat)->phone->toBe('+61412345678')->customer_id->toBe('AU.1')->unread_count->toBe(1)
        ->and($chat->context?->is($deal))->toBeTrue()
        ->and(ChatMessage::query()->sole()->text)->toBe('Do you fit tyres?')
        ->and(LeadAttribution::query()->sole()->source->key)->toBe('whatsapp')
        ->and(Activity::query()->where('type', ChatTimeline::RECEIVED)->sole())->context_id->toBe($deal->id)
        ->and(WebhookCall::query()->sole()->status)->toBe(WebhookStatus::Processed);
});

it('stores what a customer wrote encrypted', function () {
    adaWrites('wamid.1');

    expect(DB::table('chat_messages')->value('text'))->not->toContain('tyres')
        ->and(DB::table('activities')->where('type', ChatTimeline::RECEIVED)->value('summary'))->not->toContain('tyres');
});

it('files a message under the open deal of a known contact, and changes nothing about them', function () {
    $contact = Contact::factory()->create(['first_name' => 'Augusta', 'display_name' => 'Augusta', 'phone' => '0412 345 678', 'phone_e164' => '+61412345678']);
    $deal = Deal::factory()->create(['contact_id' => $contact->id]);

    adaWrites('wamid.1');

    expect(Chat::query()->sole()->context?->is($deal))->toBeTrue()
        ->and(Deal::query()->count())->toBe(1)
        ->and($contact->refresh()->display_name)->toBe('Augusta');
});

it('makes a new lead only when enough time went by since the last deal', function (int $days, int $deals) {
    adaWrites('wamid.1');
    Deal::query()->sole()->update(['status' => 'won', 'closed_at' => now(), 'won_at' => now()]);

    $this->travel($days)->days();
    adaWrites('wamid.2', ['text' => ['body' => 'Thank you!']]);

    expect(Deal::query()->count())->toBe($deals)->and(ChatMessage::query()->count())->toBe(2);
})->with(['a thank you' => [29, 1], 'a new enquiry' => [31, 2]]);

it('makes a new lead of a click on an ad at any time, and says which ad', function () {
    adaWrites('wamid.1');
    Deal::query()->sole()->update(['status' => 'lost', 'closed_at' => now(), 'lost_at' => now()]);

    adaWrites('wamid.2', ['referral' => ['source_type' => 'ad', 'source_id' => '120', 'source_url' => 'https://fb.me/x', 'headline' => 'Winter tyres', 'ctwa_clid' => 'click-1']]);

    expect(LeadAttribution::query()->latest('id')->first())->ad_id->toBe('120')->ad_name->toBe('Winter tyres')->click_ids->toBe(['ctwa_clid' => 'click-1'])
        ->and(LeadAttribution::query()->count())->toBe(2);
});

it('brings in chats without leads while the source is switched off', function () {
    LeadSource::factory()->inactive()->create(['key' => 'whatsapp', 'type' => 'chat']);

    adaWrites('wamid.1');

    expect(Chat::query()->count())->toBe(1)->and(Deal::query()->count())->toBe(0);
});

it('knows a customer who hides their number by their id, and answers them by it', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]])]);
    adaWrites('wamid.1', ['from' => null]);
    adaWrites('wamid.2', ['from' => null]);
    $chat = Chat::query()->sole();

    answer(MoneyFixtures::user(DefaultRole::Admin), $chat, ['text' => 'Yes'])->assertSessionHasNoErrors();

    expect($chat->phone)->toBeNull()->and(Contact::query()->sole()->phone)->toBeNull();
    Http::assertSent(fn (Request $request): bool => $request['recipient'] === 'AU.1' && ! isset($request['to']));

    // Later WhatsApp gives the number too: the same chat.
    adaWrites('wamid.3');
    expect(Chat::query()->sole()->phone)->toBe('+61412345678');
});

it('does not take a web address over as a name', function () {
    adaWrites('wamid.1', name: 'Win at www.evil.example');

    expect(Contact::query()->sole()->display_name)->toBe('+61412345678');
});

it('stores a reaction and a notice without asking for an answer', function () {
    adaWrites('wamid.1');
    $chat = Chat::query()->sole();
    $chat->update(['unread_count' => 0, 'done_at' => now()]);

    adaWrites('wamid.2', ['type' => 'reaction', 'text' => null, 'reaction' => ['message_id' => 'wamid.x', 'emoji' => '👍']]);
    adaWrites('wamid.3', ['type' => 'system', 'text' => null, 'system' => ['type' => 'user_changed_number', 'body' => 'Ada changed their number', 'wa_id' => '61499999999']]);

    expect($chat->refresh())->unread_count->toBe(0)->done_at->not->toBeNull()->phone->toBe('+61499999999')
        ->and(ChatMessage::query()->pluck('kind')->all())->toBe([ChatMessageKind::Text, ChatMessageKind::Reaction, ChatMessageKind::Notice]);
});

it('refuses what Meta did not sign, and leaves out other numbers', function () {
    whatsAppSends(['messages' => [['from' => '61412345678', 'id' => 'wamid.1', 'type' => 'text', 'text' => ['body' => 'Hi']]]], secret: 'guessed')->assertClientError();
    whatsAppSends(['messages' => [['from' => '61412345678', 'id' => 'wamid.1', 'type' => 'text', 'text' => ['body' => 'Hi']]]], numberId: '999')->assertSuccessful();

    expect(WebhookCall::query()->count())->toBe(0)->and(Chat::query()->count())->toBe(0);
});

it('answers the question Meta asks when the address is entered', function (string $token, int $status) {
    $this->get(route('integrations.webhooks.store', ['provider' => 'whatsapp', 'hub.mode' => 'subscribe', 'hub.verify_token' => $token, 'hub.challenge' => '4711']))->assertStatus($status);
})->with(['the right token' => ['made-up', 200], 'a guessed one' => ['guess', 403]]);

it('keeps a photo of a customer, and shows it to staff only', function () {
    Http::fake([
        'graph.facebook.com/*' => Http::response(['url' => 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=1', 'file_size' => 5]),
        'lookaside.fbsbx.com/*' => Http::response('photo'),
    ]);
    adaWrites('wamid.1', ['type' => 'image', 'text' => null, 'image' => ['id' => '77', 'mime_type' => 'image/jpeg', 'caption' => 'This one']]);
    adaWrites('wamid.2', ['type' => 'document', 'text' => null, 'document' => ['id' => '78', 'mime_type' => 'text/html', 'filename' => '../page.html']]);
    [$photo, $page] = ChatMessage::query()->orderBy('id')->get()->all();
    $address = fn (ChatMessage $message): string => route('communications.chats.file', [$message->chat_id, $message->id]);

    $this->get($address($photo))->assertRedirect(route('login'));
    $this->actingAs(MoneyFixtures::user(DefaultRole::Agent))->get($address($photo))->assertForbidden();
    $this->actingAs(MoneyFixtures::user(DefaultRole::Admin))->get($address($photo))->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff')->assertStreamedContent('photo');
    // A file that could run something is only a download.
    $this->get($address($page))->assertOk()->assertHeader('Content-Type', 'application/octet-stream')->assertDownload('.. page.html');
    // Not through another chat either.
    $this->get(route('communications.chats.file', [Chat::factory()->create(), $photo]))->assertNotFound();
});

it('fetches files from Meta only, and says when one is missing', function (array $answer) {
    Http::fake(['graph.facebook.com/*' => Http::response($answer), '*' => Http::response('stolen')]);

    adaWrites('wamid.1', ['type' => 'image', 'text' => null, 'image' => ['id' => '77', 'mime_type' => 'image/jpeg']]);

    expect(ChatMessage::query()->sole()->file)->toHaveKey('problem')->not->toHaveKey('path');
    Http::assertSentCount(1);
})->with([
    'another server' => [['url' => 'https://fbsbx.com.evil.example/x', 'file_size' => 5]],
    'too large' => [['url' => 'https://lookaside.fbsbx.com/x', 'file_size' => 26 * 1024 * 1024]],
]);

it('sends an answer once, and follows what becomes of it', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]])]);
    adaWrites('wamid.1');
    $chat = Chat::query()->sole();
    $user = MoneyFixtures::user(DefaultRole::Admin);
    $data = ['key' => fake()->uuid(), 'text' => 'Yes, tomorrow.'];

    answer($user, $chat, $data)->assertSessionHasNoErrors();
    answer($user, $chat, $data)->assertSessionHasNoErrors();
    $message = ChatMessage::query()->where('direction', 'outbound')->sole();

    expect($message)->status->toBe(ChatMessageStatus::Sent)->provider_message_id->toBe('wamid.out')->sent_by->toBe($user->id)
        ->and($chat->refresh()->unread_count)->toBe(0)
        ->and(Deal::query()->sole()->first_contacted_at)->not->toBeNull();
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://graph.facebook.com/v27.0/106540352242922/messages')
        && $request->hasHeader('Authorization', 'Bearer token-1')
        && $request['to'] === '61412345678'
        && $request['text']['body'] === 'Yes, tomorrow.');

    // Reports come in any order.
    whatsAppReports($message, 'read');
    whatsAppReports($message, 'delivered');
    expect($message->refresh()->status)->toBe(ChatMessageStatus::Read);
});

it('says why Meta did not deliver an answer', function () {
    $chat = Chat::factory()->create();
    $message = ChatMessage::factory()->outbound()->create(['chat_id' => $chat->id]);

    whatsAppReports($message, 'failed', ['errors' => [['code' => 131047, 'title' => 'Re-engagement message']]]);

    expect($message->refresh())->status->toBe(ChatMessageStatus::Failed)->error->toContain('24 hours')
        ->and(Activity::query()->where('type', ChatTimeline::NOT_SENT)->count())->toBe(1);
});

it('does not send a message again when Meta gave no clear answer, and believes a later report', function () {
    Http::fake(fn () => throw new ConnectionException('timeout'));
    $chat = Chat::factory()->create();
    $message = ChatMessage::factory()->outbound(ChatMessageStatus::Queued)->create(['chat_id' => $chat->id]);

    SendChatMessage::dispatchSync($message->id);
    expect($message->refresh())->status->toBe(ChatMessageStatus::Failed)->error->toContain('not known');

    whatsAppReports($message, 'delivered', ['id' => 'wamid.late']);
    expect($message->refresh())->status->toBe(ChatMessageStatus::Delivered)->provider_message_id->toBe('wamid.late')->error->toBeNull();
});

it('allows only an approved template after 24 hours', function () {
    Http::fake([
        'graph.facebook.com/*/message_templates*' => Http::response(['data' => [
            ['name' => 'tyres_ready', 'language' => 'en', 'components' => [['type' => 'BODY', 'text' => 'Hi {{1}}, your {{2}} are ready.']]],
            ['name' => 'with_picture', 'language' => 'en', 'components' => [['type' => 'HEADER', 'format' => 'IMAGE'], ['type' => 'BODY', 'text' => 'Look']]],
        ]]),
        'graph.facebook.com/*/messages*' => Http::response(['messages' => [['id' => 'wamid.out']]]),
    ]);
    $chat = Chat::factory()->outsideWindow()->create();
    $user = MoneyFixtures::user(DefaultRole::Admin);
    $template = ['name' => 'tyres_ready', 'language' => 'en'];

    answer($user, $chat, ['text' => 'Hello?'])->assertSessionHasErrors('text');
    answer($user, $chat, ['template' => $template, 'values' => ['Ada']])->assertSessionHasErrors('values');
    answer($user, $chat, ['template' => ['name' => 'with_picture', 'language' => 'en']])->assertSessionHasErrors('template');
    expect($this->getJson(route('communications.chats.templates', $chat))->json('templates.*.name'))->toBe(['tyres_ready']);

    answer($user, $chat, ['template' => $template, 'values' => ['Ada', 'tyres']])->assertSessionHasNoErrors();
    expect(ChatMessage::query()->sole())->text->toBe('Hi Ada, your tyres are ready.')->status->toBe(ChatMessageStatus::Sent);
    Http::assertSent(fn (Request $request): bool => ($request['type'] ?? null) === 'template' && $request['template']['components'][0]['parameters'][1]['text'] === 'tyres');
});

it('cannot answer once the number is disconnected', function () {
    $this->connection->update(['status' => ConnectionStatus::Disconnected]);

    answer(MoneyFixtures::user(DefaultRole::Admin), Chat::factory()->create(), ['text' => 'Hi'])->assertSessionHasErrors('chat');
});

it('tells the owner of the deal once until the chat is read, and does not quote the customer', function () {
    $owner = MoneyFixtures::user(DefaultRole::Agent);
    $contact = Contact::factory()->create(['phone' => '+61412345678', 'phone_e164' => '+61412345678']);
    Deal::factory()->ownedBy($owner)->create(['contact_id' => $contact->id]);
    MoneyFixtures::user(DefaultRole::Admin);

    adaWrites('wamid.1');
    adaWrites('wamid.2');

    expect(alertedUsers(NotifyChatMessage::TYPE))->toBe([$owner->id])
        ->and(json_encode(staffAlerts(NotifyChatMessage::TYPE)))->not->toContain('tyres');
});

it('checks that the number belongs to the account', function (array $answer, int $status, ConnectionStatus $result) {
    Http::fake(['graph.facebook.com/*/phone_numbers*' => Http::response($answer, $status)]);

    app(CheckConnection::class)->handle($this->connection);

    expect($this->connection->refresh()->status)->toBe($result);
})->with([
    'it does' => [['data' => [['id' => '106540352242922']]], 200, ConnectionStatus::Active],
    'another number' => [['data' => [['id' => '1']]], 200, ConnectionStatus::Error],
    'a token that expired' => [['error' => ['code' => 190]], 401, ConnectionStatus::Revoked],
]);

it('makes a lead of every message after the last deal when the quiet days are 0', function () {
    storeSettings(LeadCaptureSettings::class, ['chat_quiet_days' => 0]);
    adaWrites('wamid.1');
    Deal::query()->sole()->update(['status' => 'won', 'closed_at' => now(), 'won_at' => now()]);

    $this->travel(1)->minutes();
    adaWrites('wamid.2');

    expect(Deal::query()->count())->toBe(2);
});

it('fetches a file after the message is stored, not while Meta waits', function () {
    Bus::fake();

    adaWrites('wamid.1')->assertSuccessful();

    Http::assertNothingSent();
    expect(WebhookCall::query()->sole()->status)->toBe(WebhookStatus::Received);
});
