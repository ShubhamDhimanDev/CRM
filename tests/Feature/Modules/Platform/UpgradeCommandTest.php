<?php

use App\Modules\Platform\Actions\ApplyPack;
use App\Modules\Platform\Actions\CreateRole;
use App\Modules\Platform\Actions\SyncPermissions;
use App\Modules\Platform\Actions\UpdateRole;
use App\Modules\Platform\Contracts\PackSectionRegistry;
use App\Modules\Platform\Contracts\UpgradeStep;
use App\Modules\Platform\Contracts\UpgradeStepRegistry;
use App\Modules\Platform\Data\RoleData;
use App\Modules\Platform\Enums\ReleaseKind;
use App\Modules\Platform\Enums\ReleaseStatus;
use App\Modules\Platform\Models\CrmRelease;
use App\Modules\Platform\Models\CrmUpgradeStep;
use App\Modules\Platform\Models\InstalledPack;
use App\Modules\Platform\Models\PackRecord;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Queries\InstalledExtensions;
use App\Modules\Platform\Queries\InstalledVersion;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Feature\Modules\Platform\Fixtures\Packs\PackFixtures;
use Tests\Feature\Modules\Platform\Fixtures\Packs\RecordingSectionSeeder;
use Tests\Feature\Modules\Platform\Fixtures\Upgrades\RecordingUpgradeStep;

beforeEach(function () {
    PackFixtures::releaseLock();
    RecordingSectionSeeder::reset();
    RecordingUpgradeStep::$runs = 0;
    app()->instance(InstalledExtensions::class, new InstalledExtensions(__DIR__.'/Fixtures/no-such-installed.json'));
});

/**
 * An install of the given version with the test pack v1 applied.
 */
function installedAt(string $version): void
{
    PackFixtures::useRelease('v1');
    app(SyncPermissions::class)->handle();
    app(ApplyPack::class)->handle(PackFixtures::PACK);
    CrmRelease::factory()->installed($version)->create();
}

/**
 * The install and upgrade bookkeeping, to prove a refused upgrade changed nothing.
 *
 * @return array<string, mixed>
 */
function upgradeState(): array
{
    $rows = fn (string $table): array => DB::table($table)->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();

    return [
        'crm_releases' => $rows('crm_releases'),
        'crm_upgrade_steps' => $rows('crm_upgrade_steps'),
        'pack_records' => $rows('pack_records'),
        'roles' => $rows('roles'),
    ];
}

it('refuses to run before the CRM is installed', function () {
    $this->artisan('crm:upgrade')
        ->expectsOutputToContain('crm:install')
        ->assertFailed();

    expect(CrmRelease::query()->exists())->toBeFalse();
});

it('upgrades: runs pending upgrade steps once, applies new pack items and records the new version', function () {
    installedAt('1.0.0');
    config(['crm.version' => '1.1.0']);
    app(UpgradeStepRegistry::class)->register(RecordingUpgradeStep::class);
    PackFixtures::useRelease('v2');

    $this->artisan('crm:upgrade')->assertSuccessful();

    expect(RecordingUpgradeStep::$runs)->toBe(1)
        ->and(CrmUpgradeStep::query()->sole())->step->toBe('testing.1.1.0.backfill_labels')->version->toBe('1.1.0')
        ->and(Role::findByName('surveyor')->label)->toBe('Surveyor')
        ->and(Role::findByName('field_technician')->label)->toBe('Fitter')
        ->and(InstalledPack::query()->sole()->version)->toBe('1.1.0')
        ->and(app(InstalledVersion::class)->current())->toBe('1.1.0')
        ->and(CrmRelease::query()->where('kind', ReleaseKind::Upgrade)->sole())
        ->from_version->toBe('1.0.0')->version->toBe('1.1.0')->status->toBe(ReleaseStatus::Completed);

    $this->artisan('crm:upgrade')->assertSuccessful();

    expect(RecordingUpgradeStep::$runs)->toBe(1)
        ->and(PackRecord::query()->where('record_key', 'surveyor')->count())->toBe(1);
});

it('refuses an upgrade the version policy does not allow, before changing anything', function (string $installed, string $target, ?string $minimumFrom, string $blocker) {
    installedAt($installed);
    config(['crm.version' => $target, 'crm.upgrade.minimum_from' => $minimumFrom]);
    $before = upgradeState();

    $this->artisan('crm:upgrade')
        ->expectsOutputToContain($blocker)
        ->assertFailed();

    expect(upgradeState())->toBe($before);
})->with([
    'downgrade' => ['1.2.0', '1.1.0', null, 'a downgrade is not supported'],
    'skipping a major' => ['1.0.0', '3.0.0', null, 'skips a major version'],
    'below the minimum for the major' => ['1.3.0', '2.0.0', '1.4.0', 'needs 1.4.0 or newer installed first'],
    'pack without the target major' => ['1.4.0', '2.0.0', '1.4.0', 'does not support core major 2'],
]);

it('refuses while an installed extension does not support the target major', function () {
    installedAt('1.0.0');
    config(['crm.version' => '1.1.0']);
    $json = tempnam(sys_get_temp_dir(), 'installed');
    file_put_contents($json, json_encode(['packages' => [
        ['name' => 'client/ready', 'type' => 'crm-extension', 'extra' => ['crm' => ['core-majors' => [1]]]],
        ['name' => 'client/stale', 'type' => 'crm-extension', 'extra' => ['crm' => ['core-majors' => [0]]]],
        ['name' => 'vendor/library', 'type' => 'library'],
    ]]));
    app()->instance(InstalledExtensions::class, new InstalledExtensions($json));

    try {
        $this->artisan('crm:upgrade')
            ->expectsOutputToContain('The extension [client/stale] does not declare support for core major 1')
            ->doesntExpectOutputToContain('client/ready')
            ->assertFailed();
    } finally {
        unlink($json);
    }
});

it('refuses after an unfinished upgrade unless it is resumed, and resumes the same run', function () {
    installedAt('1.0.0');
    $failed = CrmRelease::factory()->upgrade('1.0.0', '1.1.0')->failed()->create();
    config(['crm.version' => '1.1.0']);

    $this->artisan('crm:upgrade')
        ->expectsOutputToContain('crm:upgrade --resume')
        ->assertFailed();

    $this->artisan('crm:upgrade', ['--resume' => true])->assertSuccessful();

    expect(CrmRelease::query()->where('kind', ReleaseKind::Upgrade)->sole())
        ->id->toBe($failed->id)
        ->status->toBe(ReleaseStatus::Completed)
        ->error->toBeNull();
});

it('lists the pending work on a dry run without changing anything', function () {
    installedAt('1.0.0');
    config(['crm.version' => '1.1.0']);
    app(UpgradeStepRegistry::class)->register(RecordingUpgradeStep::class);
    PackFixtures::useRelease('v2');
    $before = upgradeState();

    $this->artisan('crm:upgrade', ['--dry-run' => true])
        ->expectsOutputToContain('testing.1.1.0.backfill_labels')
        ->expectsOutputToContain('roles: surveyor')
        ->assertSuccessful();

    expect(upgradeState())->toBe($before)
        ->and(RecordingUpgradeStep::$runs)->toBe(0);
});

it('marks the upgrade failed and exits non-zero when a step fails', function () {
    installedAt('1.0.0');
    config(['crm.version' => '1.1.0']);
    app()->bind(RecordingUpgradeStep::class, fn (): UpgradeStep => new class implements UpgradeStep
    {
        public function key(): string
        {
            return 'testing.1.1.0.broken';
        }

        public function version(): string
        {
            return '1.1.0';
        }

        public function handle(): void
        {
            throw new RuntimeException('Backfill broke.');
        }
    });
    app(UpgradeStepRegistry::class)->register(RecordingUpgradeStep::class);

    $this->artisan('crm:upgrade')->assertFailed();

    expect(app(InstalledVersion::class)->current())->toBe('1.0.0')
        ->and(CrmRelease::query()->where('kind', ReleaseKind::Upgrade)->sole())
        ->status->toBe(ReleaseStatus::Failed)
        ->error->toBe('RuntimeException: Backfill broke.')
        ->and(CrmUpgradeStep::query()->exists())->toBeFalse();
});

it('stops before the upgrade steps when a migration fails', function () {
    installedAt('1.0.0');
    config(['crm.version' => '1.1.0']);
    app(UpgradeStepRegistry::class)->register(RecordingUpgradeStep::class);
    app('migrator')->path(__DIR__.'/Fixtures/BrokenMigrations');

    $this->artisan('crm:upgrade')->assertFailed();

    expect(RecordingUpgradeStep::$runs)->toBe(0)
        ->and(CrmRelease::query()->where('kind', ReleaseKind::Upgrade)->sole())
        ->status->toBe(ReleaseStatus::Failed)
        ->error->toBe('RuntimeException: Migration broke.');
});

it('keeps the SQL and its values out of the stored error', function () {
    $exception = new QueryException('sqlite', 'insert into users (email, password) values (?, ?)', ['person@example.test', 'the-hash'], new PDOException('NOT NULL constraint failed'));
    $release = CrmRelease::factory()->running()->create();

    $release->fail($exception);

    expect($release->fresh()->error)->toBe('QueryException: NOT NULL constraint failed');
});

it('refuses while another install or upgrade is running, and leaves that run alone', function (array $options) {
    installedAt('1.0.0');
    CrmRelease::factory()->upgrade('1.0.0', '1.1.0')->running()->create();
    config(['crm.version' => '1.1.0']);
    $before = upgradeState();
    $otherRun = PackFixtures::releaseLock();
    expect($otherRun->acquire())->toBeTrue();

    try {
        $this->artisan('crm:upgrade', $options)
            ->expectsOutputToContain('Another crm:install or crm:upgrade is running')
            ->assertFailed();

        expect(upgradeState())->toBe($before);
    } finally {
        $otherRun->release();
    }

    $this->artisan('crm:upgrade', ['--resume' => true])->assertSuccessful();
    expect($otherRun->acquire())->toBeTrue();
    $otherRun->release();
})->with(['plain' => [[]], 'resume' => [['--resume' => true]]]);

it('refuses code older than the last unfinished upgrade, resumed or not', function (array $options) {
    installedAt('1.0.0');
    CrmRelease::factory()->upgrade('1.0.0', '1.2.0')->failed()->create();
    config(['crm.version' => '1.1.0']);
    $before = upgradeState();

    $this->artisan('crm:upgrade', $options)
        ->expectsOutputToContain('older than the unfinished upgrade to 1.2.0')
        ->doesntExpectOutputToContain('--resume')
        ->assertFailed();

    expect(upgradeState())->toBe($before);
})->with(['plain' => [[]], 'resume' => [['--resume' => true]]]);

it('resumes with newer code than the unfinished upgrade', function () {
    installedAt('1.0.0');
    CrmRelease::factory()->upgrade('1.0.0', '1.1.0')->failed()->create();
    config(['crm.version' => '1.1.1']);

    $this->artisan('crm:upgrade', ['--resume' => true])->assertSuccessful();

    expect(app(InstalledVersion::class)->current())->toBe('1.1.1');
});

it('skips and reports a new pack role whose label is taken, and seeds it once the label is free', function () {
    installedAt('1.0.0');
    $taken = app(CreateRole::class)->handle(null, new RoleData('site_measurer', 'SURVEYOR'));
    config(['crm.version' => '1.1.0']);
    PackFixtures::useRelease('v2');
    $report = 'roles: surveyor (the label [Surveyor] is already used by the role [site_measurer]';
    $before = upgradeState();

    $this->artisan('crm:upgrade', ['--dry-run' => true])
        ->expectsOutputToContain($report)
        ->doesntExpectOutputToContain('roles: surveyor,')
        ->assertSuccessful();
    expect(upgradeState())->toBe($before);

    $this->artisan('crm:upgrade')->expectsOutputToContain($report)->assertSuccessful();

    expect(app(InstalledVersion::class)->current())->toBe('1.1.0')
        ->and(Role::query()->where('name', 'surveyor')->exists())->toBeFalse()
        ->and($taken->fresh()->label)->toBe('SURVEYOR')
        ->and(PackRecord::query()->where('record_key', 'surveyor')->exists())->toBeFalse();

    app(UpdateRole::class)->handle(null, $taken, new RoleData('site_measurer', 'Site measurer'));
    $this->artisan('crm:upgrade')->assertSuccessful();

    expect(Role::findByName('surveyor')->label)->toBe('Surveyor');
});

it('names the pack, section and item when a seeder fails', function () {
    installedAt('1.0.0');
    app(PackSectionRegistry::class)->register(RecordingSectionSeeder::class);
    RecordingSectionSeeder::$failure = new QueryException('sqlite', 'insert into deals (email) values (?)', ['person@example.test'], new PDOException('NOT NULL constraint failed'));

    $this->artisan('crm:upgrade')->assertFailed();

    expect(CrmRelease::query()->where('kind', ReleaseKind::Upgrade)->sole()->error)
        ->toBe('RuntimeException: Pack [testing-shop], item [testing_records: sales]: QueryException: NOT NULL constraint failed');
});

it('gives pack seeders the answers stored at install', function () {
    installedAt('1.0.0');
    $answers = ['currency' => 'AUD', 'tax_label' => 'GST', 'tax_rate' => '10'];
    CrmRelease::query()->sole()->update(['answers' => $answers]);
    config(['crm.version' => '1.1.0']);
    app(PackSectionRegistry::class)->register(RecordingSectionSeeder::class);

    $this->artisan('crm:upgrade')->assertSuccessful();

    expect(RecordingSectionSeeder::$answers)->toBe([$answers]);
});

it('points to the upgrade guide only when the guide exists', function (bool $exists) {
    installedAt('1.0.0');
    config(['crm.version' => '1.1.0']);
    $guide = base_path('docs/guides/upgrade-to-v1.md');
    File::partialMock()->shouldReceive('isFile')->andReturnUsing(fn (string $path): bool => $path === $guide ? $exists : is_file($path));

    $command = $this->artisan('crm:upgrade');
    $exists ? $command->expectsOutputToContain('docs/guides/upgrade-to-v1.md') : $command->doesntExpectOutputToContain('docs/guides/upgrade-to-v1.md');
    $command->assertSuccessful();
})->with(['guide exists' => true, 'no guide yet' => false]);
