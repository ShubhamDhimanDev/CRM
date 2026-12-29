<?php

use App\Models\User;
use App\Modules\Platform\Actions\CreateFirstOwner;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Contracts\PackSectionRegistry;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Contracts\UpgradeStepRegistry;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Data\Settings\TaxSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\ReleaseKind;
use App\Modules\Platform\Enums\ReleaseStatus;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\CrmRelease;
use App\Modules\Platform\Models\CrmUpgradeStep;
use App\Modules\Platform\Models\InstalledPack;
use App\Modules\Platform\Models\Role;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Prompts\Prompt;
use Tests\Feature\Modules\Platform\Fixtures\Packs\PackFixtures;
use Tests\Feature\Modules\Platform\Fixtures\Packs\RecordingSectionSeeder;
use Tests\Feature\Modules\Platform\Fixtures\Upgrades\RecordingUpgradeStep;

beforeEach(function () {
    PackFixtures::environment();
    PackFixtures::releaseLock();
    RecordingSectionSeeder::reset();
    RecordingUpgradeStep::$runs = 0;
});

/**
 * Every install flag, answering for a mobile service business.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function installFlags(array $overrides = []): array
{
    return [
        '--pack' => 'mobile-service',
        '--name' => 'Example Mobile Service',
        '--legal-name' => 'Example Mobile Service Pty Ltd',
        '--locale' => 'en-AU',
        '--timezone' => 'Australia/Sydney',
        '--currency' => 'AUD',
        '--tax-label' => 'GST',
        '--tax-rate' => '10',
        '--prices-include-tax' => true,
        '--identifier-label' => 'ABN',
        '--identifier-value' => '12 345 678 901',
        '--owner-name' => 'Olive Owner',
        '--owner-email' => 'owner@example.test',
        '--no-interaction' => true,
        ...$overrides,
    ];
}

/**
 * Every row an install writes, to prove a run changed nothing.
 *
 * @return array<string, mixed>
 */
function installState(): array
{
    $rows = fn (string $table): array => DB::table($table)->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();

    return [
        'users' => $rows('users'),
        'roles' => $rows('roles'),
        'permissions' => $rows('permissions'),
        'settings' => $rows('settings'),
        'custom_fields' => $rows('custom_fields'),
        'crm_releases' => $rows('crm_releases'),
        'crm_upgrade_steps' => $rows('crm_upgrade_steps'),
        'installed_packs' => $rows('installed_packs'),
        'pack_records' => $rows('pack_records'),
        'audit_rows' => AuditLog::query()->count(),
    ];
}

it('installs fully from flags: settings, the first pack, the Owner and the version', function () {
    app(UpgradeStepRegistry::class)->register(RecordingUpgradeStep::class);

    $this->artisan('crm:install', installFlags())
        ->expectsOutputToContain('/reset-password/')
        ->assertSuccessful();

    $settings = app(Settings::class);

    expect($settings->get(BrandSettings::class)->display_name)->toBe('Example Mobile Service')
        ->and($settings->get(BusinessSettings::class))
        ->legal_name->toBe('Example Mobile Service Pty Ltd')
        ->identifiers->toBe([['label' => 'ABN', 'value' => '12 345 678 901', 'show_on_documents' => true]])
        ->and($settings->get(RegionalSettings::class))
        ->locale->toBe('en-AU')->timezone->toBe('Australia/Sydney')->currency->toBe('AUD')
        ->business_days->toBe([1, 2, 3, 4, 5, 6])
        ->and($settings->get(TaxSettings::class))
        ->tax_label->toBe('GST')->prices_include_tax->toBeTrue()
        ->and($settings->get(TaxSettings::class)->defaultRate())->toBe(['key' => 'standard', 'name' => 'GST', 'percent' => '10.0000', 'archived' => false]);

    expect(Role::findByName('admin')->label)->toBe('Administrator')
        ->and(Role::findByName('field_technician')->label)->toBe('Fitter')
        ->and(InstalledPack::query()->sole()->key)->toBe('mobile-service');

    $owner = User::query()->sole();

    expect($owner)->email->toBe('owner@example.test')->name->toBe('Olive Owner')
        ->and($owner->email_verified_at)->not->toBeNull()
        ->and($owner->hasRole(DefaultRole::Owner->value))->toBeTrue()
        ->and(DB::table('password_reset_tokens')->where('email', 'owner@example.test')->exists())->toBeTrue();

    expect(CrmRelease::query()->sole())
        ->kind->toBe(ReleaseKind::Install)
        ->status->toBe(ReleaseStatus::Completed)
        ->version->toBe(config('crm.version'))
        ->answers->toBe([
            'pack' => 'mobile-service',
            'name' => 'Example Mobile Service',
            'locale' => 'en-AU',
            'timezone' => 'Australia/Sydney',
            'currency' => 'AUD',
            'tax_label' => 'GST',
            'tax_rate' => '10',
            'prices_include_tax' => true,
            'identifier_label' => 'ABN',
        ]);

    expect(CrmUpgradeStep::query()->pluck('step')->all())->toBe(['testing.1.1.0.backfill_labels'])
        ->and(RecordingUpgradeStep::$runs)->toBe(0);
});

it('applies the default pack when no pack is given', function () {
    $this->artisan('crm:install', installFlags(['--pack' => null]))->assertSuccessful();

    expect(InstalledPack::query()->sole()->key)->toBe(config('crm.default_pack'));
});

it('asks for missing answers and the Owner password when interactive', function () {
    PackFixtures::useRelease('v1');
    $flags = installFlags(['--pack' => PackFixtures::PACK]);
    unset($flags['--name'], $flags['--owner-email'], $flags['--no-interaction']);

    $this->artisan('crm:install', $flags)
        ->expectsQuestion('Brand name', 'Asked Brand')
        ->expectsQuestion('Email address of the first Owner', 'asked@example.test')
        ->expectsQuestion('Password for the Owner', 'Correct-Horse-Battery-9')
        ->expectsQuestion('Confirm the password', 'Correct-Horse-Battery-9')
        ->doesntExpectOutputToContain('/reset-password/')
        ->assertSuccessful();

    $owner = User::query()->sole();

    expect(app(Settings::class)->get(BrandSettings::class)->display_name)->toBe('Asked Brand')
        ->and($owner->email)->toBe('asked@example.test')
        ->and(Hash::check('Correct-Horse-Battery-9', $owner->password))->toBeTrue()
        ->and(InstalledPack::query()->sole()->key)->toBe(PackFixtures::PACK);
});

it('changes nothing when run again after a completed install', function () {
    $this->artisan('crm:install', installFlags())->assertSuccessful();
    $before = installState();

    $this->artisan('crm:install', installFlags(['--name' => 'Another Brand', '--owner-email' => 'other@example.test']))
        ->expectsOutputToContain('already installed')
        ->assertFailed();

    expect(installState())->toBe($before);
});

it('refuses before changing anything when the environment is not ready', function () {
    PackFixtures::environment(['The PHP extension [intl] is not loaded.']);
    $before = installState();

    $this->artisan('crm:install', installFlags())
        ->expectsOutputToContain('The PHP extension [intl] is not loaded.')
        ->assertFailed();

    expect(installState())->toBe($before);
});

it('refuses invalid answers before changing anything', function (array $overrides, string $message) {
    $before = installState();

    $this->artisan('crm:install', installFlags($overrides))
        ->expectsOutputToContain($message)
        ->assertFailed();

    expect(installState())->toBe($before);
})->with([
    'unknown pack' => [['--pack' => 'no-such-pack'], 'The selected pack is invalid.'],
    'unknown currency' => [['--currency' => 'XYZ'], 'The selected currency is invalid.'],
    'tax over 100%' => [['--tax-rate' => '120'], 'The tax percentage may not be greater than 100.'],
    'identifier without value' => [['--identifier-value' => null], 'The identifier value field is required when identifier label is present.'],
    'missing owner email' => [['--owner-email' => null], 'The owner email field is required.'],
]);

it('requires --force in production', function () {
    app()->detectEnvironment(fn (): string => 'production');

    // Outside the testing environment Linux shows the real prompt, which the
    // test cannot answer; Windows always falls back to the plain question.
    Prompt::fallbackWhen(true);

    $this->artisan('crm:install', installFlags())
        ->expectsConfirmation('Are you sure you want to run this command?', 'no')
        ->assertFailed();

    expect(CrmRelease::query()->exists())->toBeFalse();
});

it('resumes a failed install, keeping what the first run stored', function () {
    $failed = CrmRelease::factory()->running()->create(['version' => config('crm.version')]);
    app(UpdateSettings::class)->handle(null, BrandSettings::class, ['display_name' => 'Stored First']);
    $owner = userWithRole(DefaultRole::Owner);

    $this->artisan('crm:install', installFlags(['--name' => 'Answered Later']))
        ->expectsOutputToContain('Resuming the install')
        ->assertSuccessful();

    expect(CrmRelease::query()->sole())->id->toBe($failed->id)->status->toBe(ReleaseStatus::Completed)
        ->and(app(Settings::class)->get(BrandSettings::class)->display_name)->toBe('Stored First')
        ->and(User::query()->sole()->is($owner))->toBeTrue();
});

it('marks the install failed and exits non-zero when a step fails', function () {
    User::factory()->create(['email' => 'owner@example.test']);

    $this->artisan('crm:install', installFlags())
        ->expectsOutputToContain('The install failed')
        ->assertFailed();

    expect(CrmRelease::query()->sole())
        ->status->toBe(ReleaseStatus::Failed)
        ->error->toBe('ValidationException: The email has already been taken.');
});

it('stops when a migration fails, without creating an Owner', function () {
    app('migrator')->path(__DIR__.'/Fixtures/BrokenMigrations');

    $this->artisan('crm:install', installFlags())
        ->expectsOutputToContain('Migration broke.')
        ->assertFailed();

    expect(User::query()->exists())->toBeFalse()
        ->and(CrmRelease::query()->exists())->toBeFalse();
});

it('stores the Owner email in lower case, as sign-in expects it', function () {
    $this->artisan('crm:install', installFlags(['--owner-email' => 'Olive.Owner@Example.test']))->assertSuccessful();

    expect(User::query()->sole()->email)->toBe('olive.owner@example.test');
});

it('records the creation of the Owner', function () {
    Role::factory()->template(DefaultRole::Owner)->create();
    $owner = app(CreateFirstOwner::class)->handle('Olivia Owner', 'olivia@example.com');

    expect(AuditLog::query()->where('event', 'platform.user.created')->sole()->subject_id)->toBe($owner->id);
});

it('refuses while another install or upgrade is running, and leaves that run alone', function () {
    CrmRelease::factory()->running()->create(['version' => config('crm.version')]);
    $before = installState();
    $otherRun = PackFixtures::releaseLock();
    expect($otherRun->acquire())->toBeTrue();

    try {
        $this->artisan('crm:install', installFlags())
            ->expectsOutputToContain('Another crm:install or crm:upgrade is running')
            ->assertFailed();

        expect(installState())->toBe($before);
    } finally {
        $otherRun->release();
    }

    $this->artisan('crm:install', installFlags())->assertSuccessful();
});

it('holds the lock until the install ends, and frees it after success and failure', function (bool $fails) {
    $otherRun = PackFixtures::releaseLock();
    $heldDuringRun = null;
    User::creating(function () use ($otherRun, $fails, &$heldDuringRun): void {
        $heldDuringRun = ! $otherRun->acquire();

        if ($fails) {
            throw new RuntimeException('The insert broke.');
        }
    });

    $this->artisan('crm:install', installFlags())->assertExitCode($fails ? 1 : 0);

    expect($heldDuringRun)->toBeTrue()
        ->and($otherRun->acquire())->toBeTrue();

    $otherRun->release();
})->with(['success' => false, 'failure' => true]);

it('never creates a second Owner when another run creates one first', function () {
    Role::factory()->template(DefaultRole::Owner)->create();
    $other = null;
    DB::listen(function (QueryExecuted $query) use (&$other): void {
        if ($other === null && str_starts_with($query->sql, sqlInDialect('select "id" from "roles" where "name" = ? and "guard_name" = ?'))) {
            $other = User::factory()->create();
            $other->assignRole(DefaultRole::Owner->value);
        }
    });

    expect(fn () => app(CreateFirstOwner::class)->handle('Olive Owner', 'owner@example.test'))
        ->toThrow(LogicException::class, 'already has an active Owner')
        ->and($other)->not->toBeNull()
        ->and(User::query()->where('email', 'owner@example.test')->exists())->toBeFalse();
});

it('prints a new working set-password link when a re-run finds the Owner already created', function () {
    CrmRelease::factory()->failed()->create(['version' => config('crm.version')]);
    $owner = userWithRole(DefaultRole::Owner);

    $this->artisan('crm:install', installFlags(['--owner-email' => $owner->email]))
        ->expectsOutputToContain('/reset-password/')
        ->assertSuccessful();

    expect(DB::table('password_reset_tokens')->where('email', $owner->email)->exists())->toBeTrue();
});

it('warns when the answers of a re-run differ from the settings in effect, and stores the values in effect', function () {
    PackFixtures::useRelease('v1');
    app(PackSectionRegistry::class)->register(RecordingSectionSeeder::class);
    RecordingSectionSeeder::$failure = new RuntimeException('The first run broke.');
    $flags = installFlags(['--pack' => PackFixtures::PACK]);

    $this->artisan('crm:install', $flags)->assertFailed();
    RecordingSectionSeeder::$failure = null;

    $this->artisan('crm:install', [...$flags, '--currency' => 'NZD', '--tax-rate' => '15', '--identifier-value' => '99 999 999 999'])
        ->expectsOutputToContain('Currency: [AUD] is in effect, not [NZD]')
        ->expectsOutputToContain('Tax percentage: [10] is in effect, not [15]')
        ->expectsOutputToContain('Business identifier value: the stored value is in effect, not the one given')
        ->doesntExpectOutputToContain('99 999 999 999')
        ->doesntExpectOutputToContain('Timezone:')
        ->assertSuccessful();

    $answers = CrmRelease::query()->sole()->answers;

    expect(app(Settings::class)->get(RegionalSettings::class)->currency)->toBe('AUD')
        ->and($answers)->toMatchArray(['currency' => 'AUD', 'tax_rate' => '10', 'timezone' => 'Australia/Sydney'])
        ->and(json_encode($answers))->not->toContain('678 901')
        ->and(RecordingSectionSeeder::$answers)->toBe([$answers]);
});

it('stores the values in effect even when the re-run fails later on', function () {
    CrmRelease::factory()->failed()->create(['version' => config('crm.version'), 'answers' => ['currency' => 'AUD']]);
    app(UpdateSettings::class)->handle(null, RegionalSettings::class, ['currency' => 'AUD']);
    User::factory()->create(['email' => 'owner@example.test']);

    $this->artisan('crm:install', installFlags(['--currency' => 'NZD']))->assertFailed();

    expect(CrmRelease::query()->sole()->answers)->toMatchArray(['currency' => 'AUD', 'name' => 'Example Mobile Service']);
});

it('says nothing about differing answers when a re-run repeats the same flags', function () {
    User::factory()->create(['email' => 'owner@example.test']);
    $this->artisan('crm:install', installFlags())->assertFailed();
    User::query()->delete();

    $this->artisan('crm:install', installFlags())
        ->doesntExpectOutputToContain('is in effect, not')
        ->assertSuccessful();
});

it('warns when a re-run names another Owner than the one already created', function () {
    CrmRelease::factory()->failed()->create(['version' => config('crm.version')]);
    $owner = userWithRole(DefaultRole::Owner);

    $this->artisan('crm:install', installFlags())
        ->expectsOutputToContain("Owner email: [{$owner->email}] is in effect, not [owner@example.test]")
        ->assertSuccessful();

    expect(User::query()->sole()->is($owner))->toBeTrue();
});
