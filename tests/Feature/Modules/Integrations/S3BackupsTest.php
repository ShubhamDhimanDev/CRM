<?php

use App\Modules\Integrations\Adapters\S3\S3Backups;
use App\Modules\Integrations\Adapters\S3\S3ConnectionChecker;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\IntegrationsModule;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Platform\Actions\SetModuleEnabled;
use App\Modules\Platform\Console\DatabaseDump;
use App\Modules\Platform\Data\BackupFile;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\CrmRelease;
use App\Modules\Platform\Queries\Backups;
use App\Modules\Platform\Queries\OffServerDisk;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Modules\Integrations\Fixtures\FakeS3;
use Tests\Feature\Modules\Platform\Fixtures\FakeDatabaseDump;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;

/*
| Copies of the backups in Amazon S3, with simulated answers (TASK-0201).
*/

beforeEach(function () {
    $this->originalStorage = storage_path();
    $this->storage = sys_get_temp_dir().'/crm-s3-test-'.Str::random(10);

    foreach (['app/private', 'app/public', 'framework/cache', 'logs'] as $folder) {
        File::makeDirectory("{$this->storage}/{$folder}", recursive: true);
    }

    app()->useStoragePath($this->storage);
    config(['backup.path' => "{$this->storage}/app/backups", 'backup.password' => 'secret', 'backup.disk' => null]);

    $this->dump = new FakeDatabaseDump;
    app()->instance(DatabaseDump::class, $this->dump);
    app()->instance(Backups::class, new class extends Backups
    {
        public function isSupported(): bool
        {
            return true;
        }
    });

    $this->s3 = FakeS3::start();
    $this->connect = fn (array $settings = [], ConnectionStatus $status = ConnectionStatus::Active): IntegrationConnection => IntegrationConnection::factory()->forProvider(S3Backups::KEY)
        ->withCredentials(['access_key_id' => 'AKIAEXAMPLE', 'secret_access_key' => 'secret-key'])
        ->create(['status' => $status, 'settings' => ['bucket' => 'crm-backups', 'region' => 'ap-southeast-2', ...$settings]]);
    $this->newest = fn (): BackupFile => app(Backups::class)->all()[0];
});

afterEach(function () {
    app()->useStoragePath($this->originalStorage);
    File::deleteDirectory($this->storage);
});

it('calls nobody without a connection', function () {
    artisan('crm:backup')->assertSuccessful();

    expect($this->s3->calls)->toBe([])
        ->and(($this->newest)()->isCopiedOffServer)->toBeFalse()
        ->and(app(OffServerDisk::class)->isSetUp())->toBeFalse();
});

it('copies the backups to the bucket and deletes the ones that are no longer kept', function () {
    ($this->connect)();
    $this->s3->objects = ['crm-20200101-021500.zip' => 'old', 'notes.txt' => 'not a backup'];

    artisan('crm:backup')->assertSuccessful();

    $backup = ($this->newest)();

    expect($this->s3->objects)->toBe(['notes.txt' => 'not a backup', $backup->name() => File::get($backup->path)])
        ->and($backup->isCopiedOffServer)->toBeTrue()
        ->and($this->s3->calls[0]['host'])->toBe('crm-backups.s3.ap-southeast-2.amazonaws.com')
        ->and(array_filter($this->s3->calls, fn (array $call): bool => isset($call['values']['ACL'])))->toBe([]);
});

it('stays in its folder of a shared bucket', function () {
    ($this->connect)(['folder' => 'live']);
    $this->s3->objects = ['test/crm-20200101-021500.zip' => 'of another CRM', 'crm-20200101-021500.zip' => 'of a third'];

    artisan('crm:backup')->assertSuccessful();

    expect(array_keys($this->s3->objects))->toBe(['test/crm-20200101-021500.zip', 'crm-20200101-021500.zip', 'live/'.($this->newest)()->name()]);
});

it('uses the address of another storage', function () {
    ($this->connect)(['region' => 'auto', 'endpoint' => 'https://account.r2.cloudflarestorage.com']);

    artisan('crm:backup')->assertSuccessful();

    expect($this->s3->calls[0]['host'])->toBe('account.r2.cloudflarestorage.com')
        ->and($this->s3->calls[0]['path'])->toStartWith('/crm-backups');
});

it('copies nothing unencrypted', function () {
    ($this->connect)();
    config(['backup.password' => null]);

    artisan('crm:backup')->expectsOutputToContain('BACKUP_PASSWORD')->assertFailed();

    expect($this->s3->calls)->toBe([]);
});

it('says why a copy failed, without the keys, and makes up for it the next day', function () {
    ($this->connect)(status: ConnectionStatus::Error);
    $this->s3->refusal = ['AccessDenied', 403];
    $logged = [];
    Log::listen(function ($message) use (&$logged): void {
        $logged[] = $message->message.($message->context['exception'] ?? '');
    });

    artisan('crm:backup')->assertFailed();

    $first = ($this->newest)()->name();

    expect(app(Backups::class)->lastFailure()['message'])->toBe('The backup is on the server only. The access key is not allowed to list, read, write and delete files in this bucket.')
        ->and(implode($logged))->toContain('A backup failed')->not->toContain('AKIAEXAMPLE');

    $this->s3->refusal = null;
    artisan('crm:backup')->assertSuccessful();

    expect(array_keys($this->s3->objects))->toContain($first)
        ->and(app(Backups::class)->lastFailure())->toBeNull();
});

it('does not hold up a deploy', function () {
    ($this->connect)();
    $this->s3->isUnreachable = true;

    artisan('crm:backup', ['--reason' => 'deploy'])->assertSuccessful();

    expect($this->s3->calls)->toBe([]);
});

it('gets a backup back that is only in the bucket', function () {
    CrmRelease::factory()->installed(config('crm.version'))->create();
    ($this->connect)();
    artisan('crm:backup')->assertSuccessful();
    $name = ($this->newest)()->name();
    File::deleteDirectory("{$this->storage}/app/backups");

    artisan('crm:restore')->expectsOutputToContain($name)->assertSuccessful();
    artisan('crm:restore', ['backup' => $name, '--force' => true])->assertSuccessful();

    $download = collect($this->s3->calls)->firstWhere('command', 'GetObject');

    // Amazon's library refuses cURL options for a streamed download.
    expect($this->dump->loaded)->toBe($this->dump->contents)
        ->and($download['values']['@http'])->toHaveKey('stream', true)->not->toHaveKey('curl');
});

it('changes nothing when the bucket does not answer a restore', function () {
    ($this->connect)();
    $this->s3->isUnreachable = true;
    $name = BackupFile::nameAt(CarbonImmutable::now('UTC'));

    artisan('crm:restore')->expectsOutputToContain('The storage did not answer.')->assertSuccessful();
    artisan('crm:restore', ['backup' => $name, '--force' => true])->expectsOutputToContain('Nothing was changed')->assertFailed();

    expect(File::glob("{$this->storage}/app/backups/*.part"))->toBe([]);
});

it('counts as not set up on a server without tables, or with Integrations switched off', function (Closure $prepare) {
    ($this->connect)();
    $prepare();

    expect(app(OffServerDisk::class)->isSetUp())->toBeFalse();
})->with([
    'no tables' => [fn () => Schema::partialMock()->shouldReceive('hasTable')->andReturnFalse()],
    'switched off' => [fn () => app(SetModuleEnabled::class)->handle(null, IntegrationsModule::key(), false)],
]);

it('reports keys that can no longer be read', function () {
    $connection = ($this->connect)();
    DB::table($connection->getTable())->where('id', $connection->id)->update(['credentials' => 'made with another key']);

    artisan('crm:backup')->expectsOutputToContain('can no longer be read')->assertFailed();
});

it('tries a new connection out with a small file, and only lists a working one', function () {
    $new = ($this->connect)(status: ConnectionStatus::Pending);

    expect(app(S3ConnectionChecker::class)->check($new)->successful)->toBeTrue()
        ->and($this->s3->commands())->toEqualCanonicalizing(['ListObjectsV2', 'PutObject', 'GetObject', 'DeleteObject'])
        ->and($this->s3->objects)->toBe([]);

    $this->s3->calls = [];
    $new->status = ConnectionStatus::Active;

    expect(app(S3ConnectionChecker::class)->check($new)->successful)->toBeTrue()
        ->and($this->s3->commands())->toBe(['ListObjectsV2']);
});

it('says what is wrong with a connection', function (array $settings, ?array $refusal, string $message) {
    $connection = ($this->connect)($settings, ConnectionStatus::Pending);
    $this->s3->refusal = $refusal;

    expect(app(S3ConnectionChecker::class)->check($connection)->message)->toBe($message);
})->with([
    'keys' => [[], ['InvalidAccessKeyId', 403], 'The access key was not accepted.'],
    'bucket' => [[], ['NoSuchBucket', 404], 'There is no bucket with this name.'],
    'region' => [[], ['PermanentRedirect', 301], 'The bucket is in another region.'],
    'out of order' => [[], ['InternalError', 500], 'The storage refused with status 500.'],
]);

it('sends the keys nowhere when a value cannot be right', function (array $settings) {
    $connection = ($this->connect)($settings, ConnectionStatus::Pending);

    expect(app(S3ConnectionChecker::class)->check($connection)->successful)->toBeFalse()
        ->and($this->s3->calls)->toBe([]);
})->with([
    'bucket' => [['bucket' => 'evil.example/x']],
    'region' => [['region' => 'x.evil.example/']],
    'folder' => [['folder' => '../other']],
    'plain endpoint' => [['endpoint' => 'http://storage.example.com']],
    'address inside the network' => [['endpoint' => 'https://127.0.0.1']],
]);

it('asks for the backup password before anything else', function () {
    config(['backup.password' => null]);

    expect(app(S3ConnectionChecker::class)->check(($this->connect)(status: ConnectionStatus::Pending))->message)->toContain('BACKUP_PASSWORD')
        ->and($this->s3->calls)->toBe([]);
});

it('is offered under Connections and shows on the backups page', function () {
    $admin = staffMember(DefaultRole::Admin);
    ($this->connect)();

    actingAs($admin)->get(route('platform.backups.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('status.leavesServer', true));
    actingAs($admin)->get(route('integrations.connections.index'))->assertOk()->assertSee('Amazon S3')->assertDontSee('secret-key');
});

it('keeps the backups on the server when the administrator chooses so, and can still get older copies back', function () {
    CrmRelease::factory()->installed(config('crm.version'))->create();
    ($this->connect)();
    artisan('crm:backup')->assertSuccessful();
    $copied = ($this->newest)()->name();
    $admin = staffMember(DefaultRole::Admin);

    actingAs($admin)->put(route('platform.backups.update'), ['copy_off_server' => false])->assertRedirect(route('platform.backups.index'));
    actingAs($admin)->get(route('platform.backups.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('status.leavesServer', false)->where('status.canLeaveServer', true));
    File::deleteDirectory("{$this->storage}/app/backups");
    $this->travel(1)->minutes();
    artisan('crm:backup')->assertSuccessful();

    expect(array_keys($this->s3->objects))->toBe([$copied])
        ->and(($this->newest)()->isCopiedOffServer)->toBeFalse();

    artisan('crm:restore', ['backup' => $copied, '--force' => true])->assertSuccessful();
});

it('lets only those who manage backups choose where they are kept', function () {
    actingAs(staffMember(DefaultRole::Agent))->put(route('platform.backups.update'), ['copy_off_server' => false])->assertForbidden();
    actingAs(staffMember(DefaultRole::Admin))->put(route('platform.backups.update'), ['copy_off_server' => 'maybe'])->assertInvalid('copy_off_server');
});
