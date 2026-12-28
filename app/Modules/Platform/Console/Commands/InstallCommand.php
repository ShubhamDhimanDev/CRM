<?php

namespace App\Modules\Platform\Console\Commands;

use App\Models\User;
use App\Modules\Platform\Actions\ApplyPack;
use App\Modules\Platform\Actions\CreateFirstOwner;
use App\Modules\Platform\Actions\SyncPermissions;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Console\Concerns\HoldsReleaseLock;
use App\Modules\Platform\Console\Concerns\PrintsPackResults;
use App\Modules\Platform\Console\Concerns\RunsMigrations;
use App\Modules\Platform\Contracts\PackRegistry;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Contracts\SettingsGroup;
use App\Modules\Platform\Contracts\UpgradeStepRegistry;
use App\Modules\Platform\Data\InstallAnswers;
use App\Modules\Platform\Enums\ReleaseKind;
use App\Modules\Platform\Enums\ReleaseStatus;
use App\Modules\Platform\Models\CrmRelease;
use App\Modules\Platform\Models\CrmUpgradeStep;
use App\Modules\Platform\Queries\InstalledVersion;
use App\Modules\Platform\Queries\InstallEnvironment;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Throwable;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * Sets up one brand's install (DES-0006 "crm:install", ADR-0004 section 4):
 * environment checks, migrations, permissions and role templates, brand
 * settings from the answers, the `core` pack and the chosen industry pack,
 * and the first Owner. Runs with prompts, or fully from flags with
 * `--no-interaction`.
 *
 * Refuses once an install has completed (use `crm:upgrade`). Every step can
 * run again, so a failed install is fixed and re-run, which resumes it:
 * migrations and the permission sync only add, settings groups already
 * written are kept, pack items already seeded are skipped and an existing
 * Owner is kept. Answers that differ from what is kept are named in a
 * warning, and the values in effect are stored on the run and given to the
 * packs. No password is ever read from a flag (P8).
 *
 * Only one install or upgrade runs at a time (`ReleaseLock`).
 */
#[Signature('crm:install
    {--pack= : Industry pack key (default from config crm.default_pack)}
    {--name= : Brand display name}
    {--legal-name= : Legal business name}
    {--locale= : Locale, BCP 47 (for example en-AU)}
    {--timezone= : Timezone, IANA (for example Australia/Sydney)}
    {--currency= : Currency, ISO 4217 (for example AUD)}
    {--tax-label= : Name of the tax (for example GST)}
    {--tax-rate= : Percentage of the first tax rate (for example 10)}
    {--prices-include-tax : Prices are entered including tax}
    {--identifier-label= : Label of the business identifier (for example ABN)}
    {--identifier-value= : Value of the business identifier}
    {--owner-name= : Name of the first Owner}
    {--owner-email= : Email address of the first Owner}
    {--force : Run in production}')]
#[Description('Install the CRM for one brand: checks, migrations, settings, pack and the first Owner')]
class InstallCommand extends Command
{
    use ConfirmableTrait, HoldsReleaseLock, PrintsPackResults, RunsMigrations;

    public function handle(
        InstalledVersion $installedVersion,
        InstallEnvironment $environment,
        PackRegistry $packs,
    ): int {
        $failures = $environment->failures();

        if ($failures !== []) {
            $this->components->error('The environment is not ready; nothing was changed.');
            $this->listLines($failures);

            return self::FAILURE;
        }

        return $this->whileHoldingReleaseLock(fn (): int => $this->runInstall($installedVersion, $environment, $packs));
    }

    private function runInstall(InstalledVersion $installedVersion, InstallEnvironment $environment, PackRegistry $packs): int
    {
        if (Schema::hasTable('crm_releases') && $installedVersion->isInstalled()) {
            $this->components->error('The CRM is already installed (version '.$installedVersion->current().'). Use `php artisan crm:upgrade` to apply a new release.');

            return self::FAILURE;
        }

        if (! $this->confirmToProceed('The application is in production.')) {
            return self::FAILURE;
        }

        try {
            $answers = InstallAnswers::from($this->collectAnswers($packs));
        } catch (ValidationException $exception) {
            $this->components->error('The install answers are invalid; nothing was changed.');
            $this->listLines(array_values($exception->validator->errors()->all()));

            return self::FAILURE;
        }

        if ($environment->storageLinkMissing()) {
            $this->call('storage:link');
        }

        try {
            $this->runMigrations();
        } catch (Throwable $exception) {
            $this->components->error('The migrations failed: '.CrmRelease::describeError($exception));
            $this->line('Fix the cause and run `php artisan crm:install` again.');

            return self::FAILURE;
        }

        $previous = $installedVersion->lastRun(ReleaseKind::Install);
        $resumed = $previous !== null && $previous->status !== ReleaseStatus::Completed ? $previous : null;

        if ($resumed !== null) {
            $this->components->warn("Resuming the install that is {$resumed->status->value}.");
        }

        $release = CrmRelease::start(ReleaseKind::Install, $installedVersion->code(), null, $resumed->answers ?? $answers->toRecord(), $resumed);

        try {
            $this->install($answers, $release);
        } catch (Throwable $exception) {
            $release->fail($exception);
            $this->components->error('The install failed: '.CrmRelease::describeError($exception));
            $this->line('Fix the cause and run `php artisan crm:install` again; it resumes where it stopped.');

            return self::FAILURE;
        }

        $release->complete();
        $this->printNextSteps();

        return self::SUCCESS;
    }

    /**
     * Steps 5 to 9 of the install.
     */
    private function install(InstallAnswers $answers, CrmRelease $release): void
    {
        $sync = $this->laravel->make(SyncPermissions::class)->handle();
        $this->components->twoColumnDetail('Permissions and role templates', sprintf('%d permissions, %d roles created', count($sync->createdPermissions), count($sync->createdRoles)));

        $inEffect = $this->storeSettings($answers, $release);

        $applyPack = $this->laravel->make(ApplyPack::class);

        foreach ([PackRegistry::CORE, $answers->pack] as $pack) {
            $this->printPackResult($applyPack->handle($pack, $inEffect));
        }

        $this->createOwner($answers);

        foreach ($this->laravel->make(UpgradeStepRegistry::class)->all() as $step) {
            CrmUpgradeStep::query()->firstOrCreate(['step' => $step->key()], ['version' => $step->version(), 'ran_at' => CarbonImmutable::now('UTC')]);
        }
    }

    /**
     * Writes each settings group the answers set, unless it was written
     * before (a resumed install keeps what the first run stored), and stores
     * the values now in effect on the run, all in one transaction. Warns
     * about every answer that is not in effect.
     *
     * @return array<string, mixed> The answers in effect, without secrets
     */
    private function storeSettings(InstallAnswers $answers, CrmRelease $release): array
    {
        $settings = $this->laravel->make(Settings::class);
        $updateSettings = $this->laravel->make(UpdateSettings::class);

        [$outcomes, $settled] = DB::transaction(function () use ($answers, $release, $settings, $updateSettings): array {
            $outcomes = [];
            $groups = [];

            foreach (InstallAnswers::SETTINGS_GROUPS as $group) {
                $values = $answers->settings()[$group] ?? null;
                $store = $values !== null && ! $this->hasBeenWritten($settings, $group);

                $groups[$group] = $store ? $updateSettings->handle(null, $group, $values) : $settings->get($group);

                if ($values !== null) {
                    $outcomes[$group::group()] = $store ? 'stored' : 'kept';
                }
            }

            $settled = $answers->settledBy($groups);
            $settled['record']['pack'] = $this->laravel->make(InstalledVersion::class)->pack()->key ?? $answers->pack;
            $release->update(['answers' => $settled['record']]);

            return [$outcomes, $settled];
        });

        foreach ($outcomes as $group => $outcome) {
            $this->components->twoColumnDetail("Settings {$group}", $outcome);
        }

        $this->warnAboutUnusedAnswers($settled['differences']);

        return $settled['record'];
    }

    /**
     * @param  list<string>  $differences
     */
    private function warnAboutUnusedAnswers(array $differences): void
    {
        if ($differences === []) {
            return;
        }

        $this->components->warn('An earlier run already stored these; the answers given now were not used. Change them in the admin panel after the install.');
        $this->listLines($differences);
    }

    /**
     * @param  class-string<SettingsGroup>  $group
     */
    private function hasBeenWritten(Settings $settings, string $group): bool
    {
        return $settings->get($group)->toArray() !== $group::fromArray([])->toArray();
    }

    private function createOwner(InstallAnswers $answers): void
    {
        $createFirstOwner = $this->laravel->make(CreateFirstOwner::class);
        $owner = $createFirstOwner->activeOwner();

        if ($owner !== null) {
            $this->components->twoColumnDetail('First Owner', "kept: {$owner->email}");
            $this->warnAboutUnusedAnswers(array_values(array_filter([
                $owner->email === $answers->ownerEmail ? null : "Owner email: [{$owner->email}] is in effect, not [{$answers->ownerEmail}]",
                $owner->name === $answers->ownerName ? null : "Owner name: [{$owner->name}] is in effect, not [{$answers->ownerName}]",
            ])));
            $this->printSetPasswordLink($owner, 'If the Owner has not set a password yet, send them this new one-time link; an earlier link no longer works');

            return;
        }

        $password = $this->input->isInteractive() ? $this->askPassword() : null;
        $owner = $createFirstOwner->handle($answers->ownerName, $answers->ownerEmail, $password);
        $this->components->twoColumnDetail('First Owner', "created: {$owner->email}");

        if ($password === null) {
            $this->printSetPasswordLink($owner, 'Send this one-time link to the Owner to set their password');
        }
    }

    private function askPassword(): string
    {
        $password = password(
            label: 'Password for the Owner',
            required: true,
            validate: fn (string $value): ?string => Validator::make(['password' => $value], ['password' => [PasswordRule::default()]])->errors()->first('password') ?: null,
        );

        password(
            label: 'Confirm the password',
            required: true,
            validate: fn (string $value): ?string => $value === $password ? null : 'The passwords do not match.',
        );

        return $password;
    }

    /**
     * A one-time link to set the Owner's password, valid for the password
     * broker's expiry (60 minutes by default). A re-run prints a new one for
     * an Owner it keeps: the run that created them may have stopped before it
     * printed the first (REV-0015 finding 5).
     */
    private function printSetPasswordLink(User $owner, string $instruction): void
    {
        $token = Password::broker()->createToken($owner);
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        $this->newLine();
        $this->components->info("{$instruction} (valid for {$minutes} minutes):");
        $this->line(route('password.reset', ['token' => $token, 'email' => $owner->email]));
    }

    /**
     * The answers from flags, prompting for missing ones when interactive.
     *
     * @return array<string, mixed>
     */
    private function collectAnswers(PackRegistry $packs): array
    {
        $interactive = $this->input->isInteractive();
        $option = fn (string $name): ?string => is_string($this->option($name)) && $this->option($name) !== '' ? $this->option($name) : null;
        $ask = fn (string $name, string $label, bool $required = false, string $default = '', string $hint = ''): ?string => $option($name)
            ?? ($interactive ? text(label: $label, default: $default, required: $required, hint: $hint) : ($default === '' ? null : $default));

        $defaultPack = (string) config('crm.default_pack');
        $pack = $option('pack') ?? ($interactive
            ? (string) select(label: 'Industry pack', options: $packs->industryPacks(), default: $defaultPack)
            : $defaultPack);

        $answers = [
            'pack' => $pack,
            'name' => $ask('name', 'Brand name', required: true),
            'legal_name' => $ask('legal-name', 'Legal business name'),
            'locale' => $ask('locale', 'Locale (BCP 47)', required: true, default: 'en'),
            'timezone' => $ask('timezone', 'Timezone (IANA)', required: true, default: 'UTC'),
            'currency' => $ask('currency', 'Currency (ISO 4217)', required: true),
            'tax_label' => $ask('tax-label', 'Name of the tax', hint: 'Leave empty for none'),
            'tax_rate' => $ask('tax-rate', 'Tax percentage', hint: 'Leave empty for none'),
            'prices_include_tax' => $this->option('prices-include-tax') || ($interactive && confirm(label: 'Are prices entered including tax?', default: false)),
            'identifier_label' => $ask('identifier-label', 'Business identifier label', hint: 'Leave empty for none'),
        ];

        $answers['identifier_value'] = $answers['identifier_label'] === null ? $option('identifier-value') : $ask('identifier-value', 'Business identifier value', required: true);
        $answers['owner_name'] = $ask('owner-name', 'Name of the first Owner', required: true);
        $answers['owner_email'] = $ask('owner-email', 'Email address of the first Owner', required: true);

        return $answers;
    }

    private function printNextSteps(): void
    {
        $this->newLine();
        $this->components->info('The CRM is installed (version '.config('crm.version').').');
        $this->listLines([
            'Run a queue worker for every queue (see docs/guides) and keep it running with a process manager.',
            'Add the scheduler to cron: * * * * * php artisan schedule:run.',
            'Set up the mail domain (SPF, DKIM, DMARC) for the sending address.',
            'Create the keys for push notifications: php artisan notifications:vapid.',
            'Set BACKUP_PASSWORD, so that the daily backups are encrypted, and keep it outside the server too (see docs/guides/backups.md).',
            'Run `php artisan crm:upgrade` for every new release.',
        ]);
    }
}
