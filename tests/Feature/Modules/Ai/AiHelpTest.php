<?php

use App\Models\User;
use App\Modules\Activities\Models\Activity;
use App\Modules\Ai\Data\Settings\AiSettings;
use App\Modules\Ai\Models\DealSummary;
use App\Modules\Communications\Enums\ChatMessageStatus;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\ChatMessage;
use App\Modules\Communications\Models\Email;
use App\Modules\Communications\Models\EmailThread;
use App\Modules\Communications\Models\Mailbox;
use App\Modules\Contacts\Actions\EraseContact;
use App\Modules\Integrations\Actions\CheckConnection;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Setting;
use App\Modules\Platform\Models\Team;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

/*
| Summaries of deals and drafts of answers (#70, DES-0045), with answers of
| Claude made up from its documentation. Nothing is sent to Anthropic.
*/

beforeEach(function () {
    $this->freezeSecond();
    MoneyFixtures::business();
    Http::preventStrayRequests();
    $this->agent = MoneyFixtures::user(DefaultRole::Agent);
    $this->deal = Deal::factory()->ownedBy($this->agent, Team::factory()->withMembers([$this->agent])->create())->create(['title' => 'Four tyres']);
    $this->panel = fn (?User $user = null) => collect($this->actingAs($user ?? $this->agent)->get(route('deals.show', $this->deal))->assertOk()->inertiaProps('panels'))->firstWhere('key', 'ai.summary')['props'] ?? null;
    $this->summarise = fn (?User $user = null) => $this->actingAs($user ?? $this->agent)->post(route('ai.deals.summary', $this->deal));
    $this->chat = fn (): Chat => Chat::factory()->about($this->deal)->create(['contact_id' => $this->deal->contact_id]);
    $this->thread = fn (string $text, array $values = []) => tap(
        EmailThread::factory()->create(['context_type' => Deal::ALIAS, 'context_id' => $this->deal->id, ...$values]),
        fn (EmailThread $thread) => Email::factory()->create(['email_thread_id' => $thread->id, 'mailbox_id' => $thread->mailbox_id, 'text' => $text]),
    );
});

function connectAnthropic(): IntegrationConnection
{
    return IntegrationConnection::factory()->forProvider('anthropic')->withCredentials(['api_key' => 'sk-ant-1'])->create();
}

/** @return array<string, mixed> */
function anthropicAnswers(string $text, string $stopReason = 'end_turn'): array
{
    return ['type' => 'message', 'model' => 'claude-opus-5-6', 'stop_reason' => $stopReason, 'content' => [['type' => 'thinking', 'thinking' => '', 'signature' => 'x'], ['type' => 'text', 'text' => $text]]];
}

/** What was sent to Claude last. */
function sentToAnthropic(): string
{
    return Http::recorded()->last()[0]['messages'][0]['content'];
}

it('offers nothing and sends nothing until Claude is connected', function () {
    expect(($this->panel)())->toBeNull();
    ($this->summarise)()->assertRedirect()->assertInertiaFlash('toast.type', 'error');
    Http::assertNothingSent();
});

it('sums up a deal from what everybody who sees it may read', function () {
    connectAnthropic();
    Http::fake(['api.anthropic.com/*' => Http::response(anthropicAnswers("Wants four tyres.\n\nNext step: call."))]);
    Activity::factory()->create(['context_type' => Deal::ALIAS, 'context_id' => $this->deal->id, 'summary' => 'Note', 'body' => 'Prefers mornings']);
    ($this->thread)('Can you come on Friday?');
    ($this->thread)('Secret of a colleague', ['is_private' => true]);
    ChatMessage::factory()->for(($this->chat)())->create(['text' => 'Is it in stock?']);

    expect(($this->panel)())->toMatchArray(['service' => 'Claude (Anthropic)', 'summary' => null]);
    ($this->summarise)()->assertRedirect()->assertInertiaFlash('toast.type', 'success');

    expect(($this->panel)()['summary'])->toMatchArray(['text' => "Wants four tyres.\n\nNext step: call.", 'hasNews' => false])
        ->and(sentToAnthropic())->toContain('Four tyres', 'Prefers mornings', 'Can you come on Friday?', 'Is it in stock?')->not->toContain('Secret of a colleague')
        ->and(DB::table('deal_summaries')->value('text'))->not->toContain('tyres');
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.anthropic.com/v1/messages'
        && $request->hasHeader('x-api-key', 'sk-ant-1') && $request->hasHeader('anthropic-version', '2026-10-21')
        && $request['model'] === 'claude-opus-5-6' && $request['fallbacks'] === 'default');
});

it('keeps chats from people who may not read them', function () {
    connectAnthropic();
    Http::fake(['api.anthropic.com/*' => Http::sequence([Http::response(anthropicAnswers('With chats')), Http::response(anthropicAnswers('Without chats'))])]);
    ChatMessage::factory()->for(($this->chat)())->create(['text' => 'Is it in stock?']);
    $reader = userWithRole(roleWithPermissions(['pipelines.deal.view.all', 'contacts.contact.view.all', 'ai.text.use']));

    ($this->summarise)();
    expect(($this->panel)($reader)['summary'])->toBeNull();

    ($this->summarise)($reader);
    expect(sentToAnthropic())->not->toContain('Is it in stock?')
        ->and(($this->panel)($reader)['summary']['text'])->toBe('Without chats')
        ->and(($this->panel)()['summary']['text'])->toBe('With chats');
});

it('says when something happened since', function () {
    connectAnthropic();
    Http::fake(['api.anthropic.com/*' => Http::response(anthropicAnswers('A summary'))]);
    ($this->summarise)();

    $this->travel(5)->minutes();
    Activity::factory()->create(['context_type' => Deal::ALIAS, 'context_id' => $this->deal->id]);

    expect(($this->panel)()['summary']['hasNews'])->toBeTrue();
});

it('takes a summary back when what it was written from is gone', function (Closure $change) {
    connectAnthropic();
    Http::fake(['api.anthropic.com/*' => Http::response(anthropicAnswers('A summary'))]);
    $note = Activity::factory()->create(['context_type' => Deal::ALIAS, 'context_id' => $this->deal->id]);
    $thread = ($this->thread)('Hello');
    ($this->summarise)();
    expect(($this->panel)()['summary'])->not->toBeNull();

    $change($note, $thread);

    expect(($this->panel)()['summary'])->toBeNull();
})->with([
    'a deleted note' => [fn (Activity $note) => $note->delete()],
    'a private conversation' => [fn (Activity $note, EmailThread $thread) => $thread->update(['is_private' => true])],
    'a moved conversation' => [fn (Activity $note, EmailThread $thread) => $thread->update(['context_type' => null, 'context_id' => null])],
]);

it('says why nothing was written and keeps the last summary', function (Closure $answer, string $message) {
    connectAnthropic();
    Http::fake(['api.anthropic.com/*' => Http::sequence()->pushResponse(Http::response(anthropicAnswers('The last one')))->whenEmpty($answer())]);
    ($this->summarise)();
    ($this->summarise)()->assertInertiaFlash('toast.type', 'error')->assertInertiaFlash('toast.message', $message);

    expect(DealSummary::query()->sole()->text)->toBe('The last one');
})->with([
    'refused' => [fn () => Http::response(anthropicAnswers('The start', 'refusal')), 'Claude declined to write about this. Please write it yourself.'],
    'cut off' => [fn () => Http::response(anthropicAnswers('The start', 'max_tokens')), 'Claude did not finish the text. Try again.'],
    'empty' => [fn () => Http::response(anthropicAnswers(' ')), 'Claude did not finish the text. Try again.'],
    'no credit' => [fn () => Http::response(['type' => 'error', 'error' => ['type' => 'billing_error', 'message' => 'x']], 402), 'The Claude account has no credit left. Ask an administrator to add some.'],
    'overloaded' => [fn () => Http::response(['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'x']], 529), 'Claude does not answer at the moment. Try again in a few minutes.'],
]);

it('treats no answer as an outage', function () {
    connectAnthropic();
    Http::fake(fn () => throw new ConnectionException('timeout'));

    ($this->summarise)()->assertInertiaFlash('toast.message', 'Claude does not answer at the moment. Try again in a few minutes.');
    expect(DealSummary::query()->count())->toBe(0);
});

it('leaves out the oldest of a long history', function () {
    connectAnthropic();
    Http::fake(['api.anthropic.com/*' => Http::response(anthropicAnswers('A summary'))]);

    foreach (range(1, 30) as $day) {
        Activity::factory()->create(['context_type' => Deal::ALIAS, 'context_id' => $this->deal->id, 'occurred_at' => now()->subDays($day), 'body' => "Note {$day}. ".str_repeat('x', 5000)]);
    }

    ($this->summarise)();

    expect(sentToAnthropic())->toContain('Note 1. ', '(Older entries are left out.)')->not->toContain('Note 30. ')
        ->and(mb_strlen(sentToAnthropic()))->toBeLessThan(65_000);
});

it('is only for people who may see the deal and use AI', function () {
    connectAnthropic();

    ($this->summarise)(MoneyFixtures::user(DefaultRole::Agent))->assertForbidden();
    ($this->summarise)(userWithRole(roleWithPermissions(['pipelines.deal.view.all'])))->assertForbidden();
    Http::assertNothingSent();
});

it('deletes the summaries of an erased contact', function () {
    connectAnthropic();
    Http::fake(['api.anthropic.com/*' => Http::response(anthropicAnswers('A summary'))]);
    ($this->summarise)();
    $this->deal->update(['status' => 'lost']);

    app(EraseContact::class)->handle(adminUser(), $this->deal->contact);

    expect(DealSummary::query()->count())->toBe(0);
});

it('drafts the answer to a chat from what was typed', function () {
    connectAnthropic();
    Setting::factory()->forGroup(AiSettings::class, ['about_business' => 'We come to you.'])->create();
    Http::fake(['api.anthropic.com/*' => Http::response(anthropicAnswers('Yes, Friday at 10 works.'))]);
    $chat = ($this->chat)();
    ChatMessage::factory()->for($chat)->create(['text' => 'Can you come on Friday?']);
    ChatMessage::factory()->for($chat)->outbound(ChatMessageStatus::Failed)->create(['text' => 'Never arrived']);

    $this->actingAs($this->agent)->postJson(route('ai.chats.draft', $chat), ['notes' => 'yes 10am'])
        ->assertOk()->assertExactJson(['text' => 'Yes, Friday at 10 works.', 'problem' => null]);

    expect(sentToAnthropic())->toContain('Can you come on Friday?', 'yes 10am', 'About: Four tyres')->not->toContain('Never arrived')
        ->and(Http::recorded()->last()[0]['system'])->toContain('We come to you.')
        ->and(ChatMessage::query()->count())->toBe(2);
});

it('keeps a draft as short as the app of the chat asks', function () {
    connectAnthropic();
    IntegrationConnection::factory()->forProvider('messenger')->withCredentials(['access_token' => 'token-1', 'app_secret' => 'app-secret'])->create(['settings' => ['page_id' => '1001']]);
    Http::fake(['api.anthropic.com/*' => Http::response(anthropicAnswers(str_repeat('a', 3000)))]);
    $chat = Chat::factory()->about($this->deal)->create(['contact_id' => $this->deal->contact_id, 'channel' => 'messenger', 'account_id' => '1001']);
    ChatMessage::factory()->for($chat)->create(['text' => 'Can you come on Friday?']);

    $this->actingAs($this->agent)->postJson(route('ai.chats.draft', $chat))->assertOk()->assertJsonPath('text', str_repeat('a', 2000));
});

it('drafts the answer to an email for the owner of the mailbox alone', function () {
    connectAnthropic();
    Http::fake(['api.anthropic.com/*' => Http::response(anthropicAnswers('Dear Ada'))]);
    $thread = ($this->thread)('What does it cost?', ['mailbox_id' => Mailbox::factory()->create(['user_id' => $this->agent->id])->id]);

    $this->actingAs(MoneyFixtures::user(DefaultRole::Admin))->postJson(route('ai.emails.draft', $thread))->assertForbidden();
    $this->actingAs($this->agent)->postJson(route('ai.emails.draft', $thread))->assertOk()->assertJsonPath('text', 'Dear Ada');

    expect(sentToAnthropic())->toContain('What does it cost?');
});

it('tells the composer why there is no draft', function () {
    $chat = ($this->chat)();

    $this->actingAs($this->agent)->postJson(route('ai.chats.draft', $chat))->assertOk()
        ->assertExactJson(['text' => null, 'problem' => 'AI drafts are switched off or not connected.']);
});

it('offers drafts only while they are switched on and connected', function () {
    $chat = ($this->chat)();
    $offers = fn (): bool => $this->actingAs($this->agent)->get(route('communications.chats.show', $chat))->assertOk()->inertiaProps('canDraftReplies');
    expect($offers())->toBeFalse();

    connectAnthropic();
    expect($offers())->toBeTrue();

    $this->actingAs(MoneyFixtures::user(DefaultRole::Admin))->put(route('admin.settings.update', ['module' => 'ai', 'section' => 'help']), ['summaries' => false, 'drafts' => false, 'about_business' => ''])->assertSessionHasNoErrors();
    expect(app(Settings::class)->get(AiSettings::class))->summaries->toBeFalse()->about_business->toBeNull()
        ->and($offers())->toBeFalse()->and(($this->panel)())->toBeNull();
});

it('shows the settings to administrators', function () {
    connectAnthropic();
    $page = route('admin.settings.edit', ['module' => 'ai', 'section' => 'help']);

    $this->actingAs(MoneyFixtures::user(DefaultRole::Admin))->get($page)->assertInertia(fn (Assert $page) => $page
        ->component('ai/admin/settings/help')->where('service', 'Claude (Anthropic)')->where('values.summaries', true));
    $this->actingAs($this->agent)->get($page)->assertForbidden();
});

it('checks the connection without paying for it', function (int $status, ConnectionStatus $expected) {
    $connection = connectAnthropic();
    Http::fake(['https://api.anthropic.com/v1/models/claude-opus-5-6' => Http::response(['id' => 'claude-opus-5-6'], $status)]);

    app(CheckConnection::class)->handle($connection);

    expect($connection->refresh()->status)->toBe($expected);
})->with([
    'works' => [200, ConnectionStatus::Active],
    'refused key' => [401, ConnectionStatus::Error],
    'model not allowed' => [404, ConnectionStatus::Error],
]);
