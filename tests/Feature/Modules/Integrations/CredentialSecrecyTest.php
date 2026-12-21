<?php

use App\Modules\Integrations\Actions\CheckConnection;
use App\Modules\Integrations\Actions\ConnectProvider;
use App\Modules\Integrations\Actions\UpdateConnection;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Data\Credentials;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Models\AuditLog;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\CliDumper;
use Tests\Feature\Modules\Integrations\Fixtures\FakeProvider;

/*
| TASK-0031 criterion 1: credentials are stored with the `encrypted` cast
| and never appear in logs, audit diffs, Inertia props or exceptions.
*/

beforeEach(function () {
    $this->adapter = FakeProvider::register();
    $this->secret = 'sk_live_9f8e7d6c5b4a_secret';
    $this->newSecret = 'sk_live_1a2b3c4d5e6f_rotated';
});

it('stores credentials encrypted at rest and hides them from arrays and JSON', function () {
    $connection = IntegrationConnection::factory()->withCredentials(['api_key' => $this->secret])->create();

    $raw = DB::table('integration_connections')->where('id', $connection->id)->value('credentials');

    expect($raw)->toBeString()->not->toContain($this->secret)
        ->and(json_decode(Crypt::decryptString($raw), true))->toBe(['api_key' => $this->secret])
        ->and($connection->fresh()?->toArray())->not->toHaveKey('credentials')
        ->and($connection->toJson())->not->toContain($this->secret);
});

it('keeps credentials out of the Inertia props of the connections page', function () {
    IntegrationConnection::factory()->withCredentials(['api_key' => $this->secret, 'signing_secret' => $this->newSecret])->create();

    $response = $this->actingAs(adminUser())->get(route('integrations.connections.index'))->assertOk();

    expect(json_encode($response->inertiaPage()))->not->toContain($this->secret)->not->toContain($this->newSecret)
        ->and($response->getContent())->not->toContain($this->secret);
});

it('keeps credentials out of audit diffs and contexts for connect, update and disconnect', function () {
    Queue::fake();
    $admin = adminUser();

    $this->actingAs($admin)->post(route('integrations.connections.store'), [
        'provider' => 'fake',
        'label' => 'Main account',
        'credentials' => ['api_key' => $this->secret],
    ])->assertSessionHasNoErrors();

    $connection = IntegrationConnection::query()->sole();

    $this->actingAs($admin)->put(route('integrations.connections.update', $connection), [
        'label' => 'Renamed',
        'credentials' => ['api_key' => $this->newSecret],
    ])->assertSessionHasNoErrors();

    $this->actingAs($admin)->delete(route('integrations.connections.destroy', $connection));

    $entries = AuditLog::query()->orderBy('id')->get();

    expect($entries->pluck('event')->all())->toBe([
        'integrations.connection.connected',
        'integrations.connection.updated',
        'integrations.connection.credentials_changed',
        'integrations.connection.disconnected',
    ]);

    $stored = DB::table('audit_logs')->get()->toJson();

    expect($stored)->not->toContain($this->secret)->not->toContain($this->newSecret);
});

it('redacts the credentials attribute in any audit diff written with the model', function () {
    $connection = IntegrationConnection::factory()->withCredentials(['api_key' => $this->secret])->create();

    $entry = app(RecordAudit::class)->handle(new AuditEntry(
        event: 'integrations.connection.probed',
        subject: $connection,
        after: ['credentials' => $connection->credentials, 'connection' => $connection],
    ));

    expect(json_encode($entry->diff))->not->toContain($this->secret)
        ->and($entry->diff['after']['credentials'])->toBe('[redacted]')
        ->and($entry->diff['after']['connection']['credentials'])->toBe('[redacted]');
});

it('keeps credentials out of the logs and the stored error when a check fails', function () {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $message) use (&$logged): void {
        $logged[] = $message->message.' '.json_encode($message->context);
    });

    $connection = IntegrationConnection::factory()->withCredentials(['api_key' => $this->secret])->create();

    $this->adapter->willReturn(new RuntimeException('cURL error for https://api.fake.test/?key='.$this->secret));
    app(CheckConnection::class)->handle($connection);

    expect($connection->refresh()->last_error)->toBe('The check failed unexpectedly. Try again later.')
        ->and($logged)->toHaveCount(1)
        ->and(implode("\n", $logged))->toContain('RuntimeException')->not->toContain($this->secret);

    $this->adapter->willReturn(ConnectionCheckResult::failed('Invalid key '.$this->secret.' (401)'));
    app(CheckConnection::class)->handle($connection);

    expect($connection->refresh()->last_error)->toBe('Invalid key [redacted] (401)')
        ->and((new Credentials(['api_key' => 'ab+c/d==']))->redact('GET /?key=ab%2Bc%2Fd%3D%3D'))->toBe('GET /?key=[redacted]');
});

it('redacts a credential echoed in an encoded form', function (string $secret, string $message, string $redacted) {
    expect((new Credentials(['api_key' => $secret]))->redact($message))->toBe($redacted);
})->with([
    'JSON with escaped slashes and quotes' => ['ab/cd"ef', 'Body: '.json_encode(['key' => 'ab/cd"ef']), 'Body: {"key":"[redacted]"}'],
    'JSON with plain slashes' => ['ab/cd"ef', 'Body: '.json_encode(['key' => 'ab/cd"ef'], JSON_UNESCAPED_SLASHES), 'Body: {"key":"[redacted]"}'],
    'JSON with escaped unicode' => ['clé-secrète', 'Body: '.json_encode(['key' => 'clé-secrète']), 'Body: {"key":"[redacted]"}'],
    'URL-encoded in lower case' => ['ab+c/d==', 'GET /?key=ab%2bc%2fd%3d%3d&page=2', 'GET /?key=[redacted]&page=2'],
    'base64' => ['sk_live_9f8e7d6c5b4a', 'Bad token '.base64_encode('sk_live_9f8e7d6c5b4a').' given', 'Bad token [redacted] given'],
    'basic auth, key as the user name' => ['sk_live_9f8e7d6c5b4a', 'Authorization: Basic '.base64_encode('sk_live_9f8e7d6c5b4a:'), 'Authorization: Basic [redacted]'],
    'basic auth, key as the password of a one-letter user' => ['sk_live_9f8e7d6c5b4a', 'Authorization: Basic '.base64_encode('u:sk_live_9f8e7d6c5b4a'), 'Authorization: Basic [redacted]'],
    'basic auth, key as the password of a longer user' => ['sk_live_9f8e7d6c5b4a', 'Authorization: Basic '.base64_encode('user:sk_live_9f8e7d6c5b4a'), 'Authorization: Basic [redacted]'],
    'URL-safe base64' => ["\xfb\xef\xbe\xff\xfe\xfd12", 'state='.strtr(base64_encode("\xfb\xef\xbe\xff\xfe\xfd12"), '+/', '-_').' refused', 'state=[redacted] refused'],
    'URL-encoded base64' => ["\xfb\xef\xbe\xff\xfe\xfd12", 'state='.rawurlencode(base64_encode("\xfb\xef\xbe\xff\xfe\xfd12")).' refused', 'state=[redacted] refused'],
    'nothing to redact' => ['sk_live_9f8e7d6c5b4a', 'HTTP 401 from https://api.fake.test/v1/accounts/42 (invalid_api_key)', 'HTTP 401 from https://api.fake.test/v1/accounts/42 (invalid_api_key)'],
]);

it('keeps credentials out of exceptions thrown while connecting or updating', function () {
    Queue::fake();
    IntegrationConnection::factory()->withCredentials(['api_key' => 'sk_live_existing'])->create();

    /*
     * Whether a stack trace argument holds the secret in plain text: strings
     * and arrays at any depth, the variables closures captured, and how
     * `Credentials` prints itself (what a trace dump or error page shows).
     */
    $leaks = function (mixed $value, string $secret, int $depth = 0) use (&$leaks): bool {
        return $depth <= 6 && match (true) {
            is_string($value) => str_contains($value, $secret),
            is_array($value) => array_any($value, fn (mixed $item): bool => $leaks($item, $secret, $depth + 1)),
            $value instanceof Closure => $leaks((new ReflectionFunction($value))->getStaticVariables(), $secret, $depth + 1),
            $value instanceof Credentials => str_contains(print_r($value, true), $secret),
            default => false,
        };
    };

    try {
        app(ConnectProvider::class)->handle(null, 'fake', 'Second', [], new Credentials(['api_key' => $this->secret]));
        $this->fail('Expected a validation exception.');
    } catch (ValidationException $exception) {
        expect((string) $exception)->not->toContain($this->secret)
            ->and($leaks(array_column($exception->getTrace(), 'args'), $this->secret))->toBeFalse()
            ->and(json_encode($exception->errors()))->not->toContain($this->secret);
    }

    $disconnected = IntegrationConnection::factory()->disconnected()->create();

    try {
        app(UpdateConnection::class)->handle(null, $disconnected, 'Renamed', [], new Credentials(['api_key' => $this->newSecret]));
        $this->fail('Expected a validation exception.');
    } catch (ValidationException $exception) {
        expect((string) $exception)->not->toContain($this->newSecret)
            ->and($leaks(array_column($exception->getTrace(), 'args'), $this->newSecret))->toBeFalse();
    }
});

it('never flashes typed credentials back to the session when validation fails', function () {
    $this->actingAs(adminUser())
        ->from(route('integrations.connections.index'))
        ->post(route('integrations.connections.store'), [
            'provider' => 'fake',
            'label' => '',
            'credentials' => ['api_key' => $this->secret],
        ])
        ->assertSessionHasErrors('label');

    expect(session()->getOldInput())->toHaveKey('provider')->not->toHaveKey('credentials')
        ->and(json_encode(session()->all()))->not->toContain($this->secret);
});

it('masks credential values when dumped and refuses to serialise them', function () {
    $credentials = new Credentials(['api_key' => $this->secret]);

    $dump = (string) (new CliDumper)->dump((new VarCloner)->cloneVar($credentials), true);
    ob_start();
    var_dump($credentials);
    $varDump = (string) ob_get_clean();

    expect(print_r($credentials, true))->not->toContain($this->secret)->toContain('[redacted]')
        ->and($varDump)->not->toContain($this->secret)->toContain('[redacted]')
        ->and($dump)->not->toContain($this->secret)->toContain('[redacted]')
        ->and(var_export($credentials, true))->not->toContain($this->secret)
        ->and(print_r((array) $credentials, true))->not->toContain($this->secret)
        ->and(json_encode($credentials))->toBe('{"api_key":"[redacted]"}')
        ->and(fn () => serialize($credentials))->toThrow(LogicException::class);
});
