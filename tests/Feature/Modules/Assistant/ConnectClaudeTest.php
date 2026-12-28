<?php

use App\Models\User;
use App\Modules\Assistant\Actions\CreateSigningKeys;
use App\Modules\Assistant\Actions\DeleteUnusedClients;
use App\Modules\Platform\Actions\DeactivateUser;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Laravel\Passport\Passport;

const CLAUDE_CALLBACK = 'https://claude.ai/api/mcp/auth_callback';

beforeEach(function () {
    $this->withoutVite();
    useSigningKeys();
});

/**
 * Connects a Claude as the user: registration, consent and the first token.
 *
 * @return array{client: string, access_token: string, refresh_token: string}
 */
function connectClaude(User $user): array
{
    $client = test()->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [CLAUDE_CALLBACK]])->assertCreated()->json('client_id');
    $verifier = Str::random(64);

    test()->actingAs($user, 'web')->withSession(['auth.password_confirmed_at' => time()])
        ->get('/oauth/authorize?'.http_build_query([
            'client_id' => $client, 'redirect_uri' => CLAUDE_CALLBACK, 'response_type' => 'code', 'scope' => 'mcp:use', 'state' => 'abc',
            'code_challenge' => strtr(rtrim(base64_encode(hash('sha256', $verifier, true)), '='), '+/', '-_'), 'code_challenge_method' => 'S256',
        ]))->assertOk()->assertSee('claude.ai')->assertSee($user->email);

    $location = test()->post('/oauth/authorize', ['auth_token' => session('authToken')])->assertRedirect()->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    expect($location)->toStartWith(CLAUDE_CALLBACK)->and($query['state'])->toBe('abc');

    $tokens = test()->post('/oauth/token', [
        'grant_type' => 'authorization_code', 'client_id' => $client, 'redirect_uri' => CLAUDE_CALLBACK, 'code' => $query['code'], 'code_verifier' => $verifier,
    ])->assertOk()->json();

    Auth::forgetGuards();

    return ['client' => $client, ...$tokens];
}

function mcpStatus(string $token): int
{
    Auth::forgetGuards();

    return test()->withToken($token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->getStatusCode();
}

test('claude finds out how to connect', function () {
    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
        ->assertUnauthorized()
        ->assertHeader('WWW-Authenticate', 'Bearer realm="mcp", resource_metadata="'.url('/.well-known/oauth-protected-resource/mcp').'"');

    $this->getJson('/.well-known/oauth-protected-resource/mcp')->assertOk()->assertJsonPath('resource', url('/mcp'));
    $this->getJson('/.well-known/oauth-authorization-server')->assertOk()->assertJsonPath('registration_endpoint', url('/oauth/register'));
});

test('a user connects claude, which can renew its access', function () {
    $tokens = connectClaude(userWithRole(DefaultRole::Owner));

    expect(mcpStatus($tokens['access_token']))->toBe(200);

    $renewed = $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $tokens['client'], 'refresh_token' => $tokens['refresh_token']])->assertOk()->json();

    expect(mcpStatus($renewed['access_token']))->toBe(200)
        ->and(mcpStatus($tokens['access_token']))->toBe(401);
});

test('connecting asks for the password and the permission', function () {
    $client = $this->postJson('/oauth/register', ['redirect_uris' => [CLAUDE_CALLBACK]])->json('client_id');
    $address = "/oauth/authorize?client_id={$client}";

    $this->get($address)->assertRedirect(route('login'));
    $this->actingAs(userWithRole(DefaultRole::Owner))->get($address)->assertRedirect(route('password.confirm'));
    $this->actingAs(userWithPermissions(['platform.team.view']))->withSession(['auth.password_confirmed_at' => time()])->get($address)->assertForbidden();
});

test('the consent page opens as a full page after signing in', function () {
    $this->actingAs(userWithRole(DefaultRole::Owner))
        ->get('/oauth/authorize?client_id=1', ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', url('/oauth/authorize?client_id=1'));
});

test('only claude and the own computer can be sent the access', function (string $address, int $status) {
    $this->postJson('/oauth/register', ['redirect_uris' => [$address]])->assertStatus($status);
})->with([
    ['https://claude.com/api/mcp/auth_callback', 201],
    ['http://localhost:33418/callback', 201],
    ['https://claude.ai.example.com/callback', 400],
    ['https://example.com/callback', 400],
]);

test('the claude page lists the own connections and disconnects one for good', function () {
    $owner = userWithRole(DefaultRole::Owner);
    $other = userWithRole(DefaultRole::Owner);
    $tokens = connectClaude($owner);

    $this->actingAs($other, 'web')->get(route('assistant.connections.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('assistant/admin/connections')->has('connections', 0));
    $this->actingAs($other, 'web')->delete(route('assistant.connections.destroy', $tokens['client']));
    expect(mcpStatus($tokens['access_token']))->toBe(200);

    $this->actingAs($owner, 'web')->get(route('assistant.connections.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('connections.0.name', 'Claude')->where('serverUrl', url('/mcp')));
    $this->actingAs($owner, 'web')->delete(route('assistant.connections.destroy', $tokens['client']))->assertRedirect();

    expect(mcpStatus($tokens['access_token']))->toBe(401);
    $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $tokens['client'], 'refresh_token' => $tokens['refresh_token']])->assertBadRequest();
});

test('deactivating a user and resetting a password end the connection', function (string $reason) {
    $user = userWithRole(DefaultRole::Owner);
    userWithRole(DefaultRole::Owner);
    $tokens = connectClaude($user);

    match ($reason) {
        'deactivated' => app(DeactivateUser::class)->handle(null, $user),
        'password reset' => event(new PasswordReset($user)),
    };

    expect(Passport::token()->newQuery()->where('revoked', false)->count())->toBe(0)
        ->and(Passport::refreshToken()->newQuery()->where('revoked', false)->count())->toBe(0)
        ->and(mcpStatus($tokens['access_token']))->toBe(401);
})->with(['deactivated', 'password reset']);

test('the signing keys are made once and only their owner can read them', function () {
    config(['passport.private_key' => null, 'passport.public_key' => null]);
    $directory = sys_get_temp_dir().'/crm-keys-'.Str::random(8);
    mkdir($directory);
    $before = Passport::$keyPath;
    Passport::loadKeysFrom($directory);

    try {
        // The first request of a new install, before anybody signed in.
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertUnauthorized();
        $key = file_get_contents($directory.'/oauth-private.key');
        app(CreateSigningKeys::class)->handle();

        expect(file_get_contents($directory.'/oauth-private.key'))->toBe($key)->toContain('PRIVATE KEY')
            ->and(file_get_contents($directory.'/oauth-public.key'))->toContain('PUBLIC KEY');

        if (PHP_OS_FAMILY !== 'Windows') {
            expect(fileperms($directory.'/oauth-private.key') & 0777)->toBe(0600);
        }
    } finally {
        Passport::$keyPath = $before;
        array_map(unlink(...), glob($directory.'/*') ?: []);
        rmdir($directory);
    }
});

test('connecting claude is in the audit log', function () {
    $user = userWithRole(DefaultRole::Owner);
    connectClaude($user);

    $entry = AuditLog::query()->where('event', 'assistant.connection.connected')->sole();

    expect($entry->actor_id)->toBe($user->id)
        ->and($entry->subject_id)->toBe($user->id)
        ->and($entry->context['client'])->toBe('Claude');
});

test('clients nobody signed in to are deleted after a while', function () {
    $register = fn (): string => $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [CLAUDE_CALLBACK]])->assertCreated()->json('client_id');

    $old = $register();
    $unused = $register();
    $used = connectClaude(userWithRole(DefaultRole::Owner))['client'];
    Passport::client()->newQuery()->whereKey($old)->update(['created_at' => now()->subDays(20)]);
    Passport::client()->newQuery()->whereKey([$unused, $used])->update(['created_at' => now()->subDays(3)]);
    $new = $register();

    expect(app(DeleteUnusedClients::class)->handle())->toBe(1)
        ->and(Passport::client()->newQuery()->pluck('id')->all())->toEqualCanonicalizing([$old, $used, $new]);
});
