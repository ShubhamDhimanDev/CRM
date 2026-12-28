<?php

use App\Modules\Platform\Actions\PruneBackups;
use App\Modules\Platform\Console\DatabaseDump;
use App\Modules\Platform\Data\BackupFile;
use App\Modules\Platform\Events\BackupFailed;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\CrmRelease;
use App\Modules\Platform\Notifications\BackupFailedAlert;
use App\Modules\Platform\Queries\Backups;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Modules\Platform\Fixtures\FakeDatabaseDump;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;

/*
| A storage folder of its own: these tests replace the uploaded files.
*/
beforeEach(function () {
    $this->originalStorage = storage_path();
    $this->storage = sys_get_temp_dir().'/crm-backup-test-'.Str::random(10);

    foreach (['app/private', 'app/public', 'framework/cache', 'logs'] as $folder) {
        File::makeDirectory("{$this->storage}/{$folder}", recursive: true);
    }

    app()->useStoragePath($this->storage);
    config(['backup.path' => "{$this->storage}/app/backups", 'backup.password' => null, 'backup.disk' => null]);

    $this->dump = new FakeDatabaseDump;
    app()->instance(DatabaseDump::class, $this->dump);
    app()->instance(Backups::class, new class extends Backups
    {
        public function isSupported(): bool
        {
            return true;
        }
    });

    File::put("{$this->storage}/app/private/quote.pdf", 'a quote');
    File::put("{$this->storage}/app/public/logo.png", 'a logo');
    File::put("{$this->storage}/oauth-private.key", 'a key');
});

afterEach(function () {
    app()->useStoragePath($this->originalStorage);
    File::deleteDirectory($this->storage);
});

function newestBackup(): BackupFile
{
    return app(Backups::class)->all()[0];
}

test('a backup holds the database, the uploaded files and the keys, for nobody else to read', function () {
    artisan('crm:backup')->assertSuccessful();

    $backup = newestBackup();
    $zip = new ZipArchive;
    $zip->open($backup->path);

    expect($zip->getFromName('database.sql'))->toBe($this->dump->contents)
        ->and($zip->getFromName('private/quote.pdf'))->toBe('a quote')
        ->and($zip->getFromName('public/logo.png'))->toBe('a logo')
        ->and($zip->getFromName('keys/oauth-private.key'))->toBe('a key')
        ->and($backup->isEncrypted)->toBeFalse()
        ->and($backup->reason?->value)->toBe('manual')
        ->and(fileperms($backup->path) & 0777)->toBe(0600)
        ->and(fileperms(dirname($backup->path)) & 0777)->toBe(0700)
        ->and(File::directories(dirname($backup->path)))->toBe([]);
});

test('with a password, a backup cannot be read without it', function () {
    config(['backup.password' => 'a long password']);

    artisan('crm:backup')->assertSuccessful();

    $zip = new ZipArchive;
    $zip->open(newestBackup()->path);

    expect(newestBackup()->isEncrypted)->toBeTrue()
        ->and(@$zip->getFromName('database.sql'))->toBeFalse()
        ->and(@$zip->getFromName('private/quote.pdf'))->toBeFalse();

    $zip->setPassword('a long password');
    expect($zip->getFromName('database.sql'))->toBe($this->dump->contents);
});

test('a backup into a folder that is handed out is refused', function (string $folder) {
    config(['backup.path' => "{$this->storage}/{$folder}"]);

    artisan('crm:backup')->assertFailed();

    expect(app(Backups::class)->all())->toBe([]);
})->with(['app/public/backups', 'app/private/backups']);

test('a failed backup is shown, alerted, and forgotten after the next good one', function () {
    Notification::fake();
    Event::fake([BackupFailed::class]);
    config(['queue.failed_alert.mail_to' => 'ops@example.com']);
    $this->dump->fails = true;

    artisan('crm:backup')->assertFailed();

    expect(app(Backups::class)->lastFailure()['message'])->toContain('could not be written out')
        ->and(app(Backups::class)->all())->toBe([])
        ->and(File::directories("{$this->storage}/app/backups"))->toBe([]);
    Event::assertDispatched(BackupFailed::class);
    Notification::assertSentOnDemand(BackupFailedAlert::class, fn (BackupFailedAlert $alert, array $channels, AnonymousNotifiable $to): bool => $to->routes['mail'] === ['ops@example.com']);

    $this->dump->fails = false;
    artisan('crm:backup')->assertSuccessful();

    expect(app(Backups::class)->lastFailure())->toBeNull();
});

test('the people who look after the backups are notified of a failure', function () {
    $admin = adminUser();
    $other = userWithPermissions([]);

    BackupFailed::dispatch('The disk is full.');

    expect($admin->notifications()->count())->toBe(1)
        ->and($other->notifications()->count())->toBe(0);
});

test('encrypted backups are copied off the server, also ones an earlier run could not copy', function () {
    $disk = Storage::fake('offsite');
    config(['backup.password' => 'secret']);
    artisan('crm:backup')->assertSuccessful();
    $first = newestBackup()->name();

    config(['backup.disk' => 'offsite']);
    artisan('crm:backup')->assertSuccessful();

    expect($disk->files())->toBe([$first, newestBackup()->name()])
        ->and(newestBackup()->isCopiedOffServer)->toBeTrue();
});

test('nothing leaves the server unencrypted', function () {
    $disk = Storage::fake('offsite');
    config(['backup.disk' => 'offsite']);

    artisan('crm:backup')->expectsOutputToContain('BACKUP_PASSWORD')->assertFailed();

    expect($disk->files())->toBe([])->and(app(Backups::class)->all())->toHaveCount(1);
});

test('all new backups are kept, then one a day, then one a week', function () {
    $now = CarbonImmutable::parse('2026-12-28 12:00', 'UTC');
    $name = fn (string $time): string => BackupFile::nameAt(CarbonImmutable::parse($time, 'UTC'));

    $kept = [
        $name('2026-12-28 02:15'), $name('2026-12-28 01:00'), $name('2026-12-27 02:15'),
        $name('2026-12-20 18:00'),
        $name('2026-12-13 02:15'),
    ];
    $expired = [
        $name('2026-12-20 02:15'),
        $name('2026-12-12 02:15'), $name('2026-12-07 02:15'),
        $name('2026-10-01 02:15'),
    ];

    expect(app(PruneBackups::class)->expired([...$kept, ...$expired, 'notes.txt', 'crm-copy.zip'], $now))->toEqualCanonicalizing($expired)
        ->and(app(PruneBackups::class)->expired([$name('2020-01-01 02:15')], $now))->toBe([]);
});

test('an old backup is deleted after a new one was made', function () {
    File::ensureDirectoryExists("{$this->storage}/app/backups");
    $old = "{$this->storage}/app/backups/crm-20200101-021500.zip";
    File::put($old, 'old');

    artisan('crm:backup')->assertSuccessful();

    expect(file_exists($old))->toBeFalse()->and(app(Backups::class)->all())->toHaveCount(1);
});

test('a restore puts the database, the files and the keys back', function () {
    CrmRelease::factory()->installed(config('crm.version'))->create();
    config(['backup.password' => 'secret']);
    artisan('crm:backup')->assertSuccessful();
    $name = newestBackup()->name();

    File::delete("{$this->storage}/app/private/quote.pdf");
    File::put("{$this->storage}/app/public/later.png", 'uploaded later');
    File::put("{$this->storage}/oauth-private.key", 'another key');

    artisan('crm:restore', ['backup' => $name, '--force' => true])->assertSuccessful();

    expect($this->dump->loaded)->toBe($this->dump->contents)
        ->and(File::get("{$this->storage}/app/private/quote.pdf"))->toBe('a quote')
        ->and(file_exists("{$this->storage}/app/public/later.png"))->toBeFalse()
        ->and(File::get("{$this->storage}/oauth-private.key"))->toBe('a key')
        ->and(newestBackup()->reason?->value)->toBe('restore')
        ->and(app()->isDownForMaintenance())->toBeFalse()
        ->and(File::glob("{$this->storage}/app/.restore-*"))->toBe([])
        ->and(AuditLog::query()->where('event', 'platform.backup.restored')->count())->toBe(1);
});

test('a backup that is only off the server is fetched for a restore', function () {
    CrmRelease::factory()->installed(config('crm.version'))->create();
    Storage::fake('offsite');
    config(['backup.password' => 'secret', 'backup.disk' => 'offsite']);
    artisan('crm:backup')->assertSuccessful();
    $name = newestBackup()->name();
    File::deleteDirectory("{$this->storage}/app/backups");

    artisan('crm:restore', ['backup' => $name, '--force' => true])->assertSuccessful();

    expect($this->dump->loaded)->toBe($this->dump->contents);
});

test('a restore that does not fit changes nothing', function (Closure $spoil) {
    config(['backup.password' => 'secret']);
    artisan('crm:backup')->assertSuccessful();
    $path = newestBackup()->path;
    $spoil($this, $path);

    artisan('crm:restore', ['backup' => $path, '--force' => true, '--no-interaction' => true])
        ->expectsOutputToContain('Nothing was changed')
        ->assertFailed();

    expect($this->dump->loaded)->toBeNull()
        ->and(File::get("{$this->storage}/app/private/quote.pdf"))->toBe('a quote')
        ->and(app()->isDownForMaintenance())->toBeFalse();
})->with([
    'another password' => [fn () => config(['backup.password' => 'wrong'])],
    'another kind of database' => [fn ($test) => $test->dump->engine = 'mysql'],
    'older code' => [fn () => config(['crm.version' => '0.9.0'])],
    'a damaged file' => [fn ($test, string $path) => file_put_contents($path, substr((string) file_get_contents($path), 0, 200))],
    'another APP_KEY' => [function ($test, string $path): void {
        $zip = new ZipArchive;
        $zip->open($path);
        $zip->addFromString('env', "APP_KEY=base64:another\n");
        $zip->setEncryptionName('env', ZipArchive::EM_AES_256, 'secret');
        $zip->close();
    }],
]);

test('the backup runs daily, and within a minute when it was asked for', function () {
    $events = collect(app(Schedule::class)->events())->filter(fn (ScheduledEvent $event): bool => str_contains((string) $event->command, 'crm:backup'))->values();

    expect($events->pluck('expression')->all())->toBe(['15 2 * * *', '* * * * *'])
        ->and($events->every(fn (ScheduledEvent $event): bool => $event->runInBackground))->toBeTrue();
});

test('the backups page lists the backups and takes a request for one', function () {
    artisan('crm:backup')->assertSuccessful();
    $admin = adminUser();

    actingAs($admin)->get(route('platform.backups.index'))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('platform/admin/backups')
        ->has('backups', 1)
        ->where('backups.0.name', newestBackup()->name())
        ->missing('backups.0.path')
        ->where('status.isRequested', false));

    actingAs($admin)->post(route('platform.backups.store'))->assertRedirect(route('platform.backups.index'));

    expect(app(Backups::class)->isRequested())->toBeTrue()
        ->and(AuditLog::query()->where('event', 'platform.backup.requested')->count())->toBe(1);

    artisan('crm:backup')->assertSuccessful();

    expect(app(Backups::class)->isRequested())->toBeFalse();
});

test('the backups page needs its permission', function () {
    $user = userWithPermissions([]);

    actingAs($user)->get(route('platform.backups.index'))->assertForbidden();
    actingAs($user)->post(route('platform.backups.store'))->assertForbidden();
});

/*
| With the real programs. The dump cannot see what this test has not
| committed, so it is compared by its tables and the migrations.
*/
test('a dump of MySQL or MariaDB can be loaded into an empty database', function () {
    if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
        $this->markTestSkipped('Needs MySQL or MariaDB.');
    }

    $original = config()->string('database.default');
    $copy = DB::connection()->getDatabaseName().'_restored';
    config(['database.connections.backup_admin' => config("database.connections.{$original}")]);
    config(['database.connections.backup_copy' => ['database' => $copy, 'url' => null] + config("database.connections.{$original}")]);
    $tables = fn (): array => collect(DB::connection()->getSchemaBuilder()->getTables(DB::connection()->getDatabaseName()))->pluck('name')->sort()->values()->all();

    $expectedTables = $tables();
    $expectedMigrations = DB::table('migrations')->orderBy('id')->pluck('migration')->all();
    $path = "{$this->storage}/database.sql";
    $dump = new DatabaseDump;
    $dump->write($path);

    DB::connection('backup_admin')->statement("create database `{$copy}`");

    try {
        config(['database.default' => 'backup_copy']);
        $dump->load($path);

        expect($tables())->toBe($expectedTables)
            ->and(DB::table('migrations')->orderBy('id')->pluck('migration')->all())->toBe($expectedMigrations);
    } finally {
        config(['database.default' => $original]);
        DB::connection('backup_admin')->statement("drop database `{$copy}`");
        DB::purge('backup_admin');
        DB::purge('backup_copy');
    }
});
