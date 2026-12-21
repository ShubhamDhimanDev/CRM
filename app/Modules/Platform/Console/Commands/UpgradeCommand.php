<?php

namespace App\Modules\Platform\Console\Commands;

use App\Modules\Platform\Actions\ApplyPack;
use App\Modules\Platform\Actions\RefreshAuthorization;
use App\Modules\Platform\Actions\SyncPermissions;
use App\Modules\Platform\Console\Concerns\HoldsReleaseLock;
use App\Modules\Platform\Console\Concerns\PrintsPackResults;
use App\Modules\Platform\Console\Concerns\RunsMigrations;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Contracts\PackRegistry;
use App\Modules\Platform\Contracts\PackSectionRegistry;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Contracts\UpgradeStep;
use App\Modules\Platform\Contracts\UpgradeStepRegistry;
use App\Modules\Platform\Data\CrmVersion;
use App\Modules\Platform\Enums\ReleaseKind;
use App\Modules\Platform\Models\CrmRelease;
use App\Modules\Platform\Models\CrmUpgradeStep;
use App\Modules\Platform\Queries\InstalledVersion;
use App\Modules\Platform\Queries\UpgradeChecks;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Applies a new core release to an install (DES-0006 "crm:upgrade",
 * ADR-0004 section 5, ADR-0008 section 6), run by the deploy checklist
 * instead of `migrate --force`.
 *
 * Every compatibility check runs before any change: no downgrade, at most
 * one major at a time, the minimum version for a major jump, the installed
 * pack and every installed extension supporting the target major, and no
 * unfinished previous upgrade unless `--resume`, which code older than that
 * upgrade may not use. Then: migrations, pending
 * upgrade steps in version order, the permission sync, the `core` and
 * installed packs again (new items only), and fresh caches. Re-running at
 * the same version is safe. Only one install or upgrade runs at a time.
 */
#[Signature('crm:upgrade
    {--dry-run : Run the checks and list the pending work without changing anything}
    {--resume : Resume an upgrade that failed or never finished}
    {--force : Run in production}')]
#[Description('Upgrade the CRM to the code version: checks, migrations, upgrade steps and new pack data')]
class UpgradeCommand extends Command
{
    use ConfirmableTrait, HoldsReleaseLock, PrintsPackResults, RunsMigrations;

    public function handle(InstalledVersion $installedVersion, UpgradeChecks $checks): int
    {
        return $this->whileHoldingReleaseLock(fn (): int => $this->runUpgrade($installedVersion, $checks));
    }

    private function runUpgrade(InstalledVersion $installedVersion, UpgradeChecks $checks): int
    {
        $installed = Schema::hasTable('crm_releases') ? $installedVersion->current() : null;

        if ($installed === null) {
            $this->components->error('The CRM is not installed yet. Run `php artisan crm:install` first.');

            return self::FAILURE;
        }

        $target = $installedVersion->code();
        $blockers = $checks->blockers($installed, $target, (bool) $this->option('resume'));

        if ($blockers !== []) {
            $this->components->error("The upgrade from {$installed} to {$target} cannot start; nothing was changed.");
            $this->listLines($blockers);

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->printPendingWork($installed, $target);

            return self::SUCCESS;
        }

        if (! $this->confirmToProceed('The application is in production.')) {
            return self::FAILURE;
        }

        $previous = $installedVersion->lastRun(ReleaseKind::Upgrade);
        $resumed = $this->option('resume') && $previous !== null && $previous->version === $target && ! $previous->isCompleted() ? $previous : null;
        $release = CrmRelease::start(ReleaseKind::Upgrade, $target, $installed, resumed: $resumed);

        try {
            $this->upgrade($installedVersion);
        } catch (Throwable $exception) {
            $release->fail($exception);
            $this->components->error('The upgrade failed: '.CrmRelease::describeError($exception));
            $this->line('Restore the pre-deploy backup and check out the previous release, or fix the cause and run `php artisan crm:upgrade --resume`.');

            return self::FAILURE;
        }

        $release->complete();

        $this->components->info("The CRM is upgraded to {$target}.");
        $guide = 'docs/guides/upgrade-to-v'.CrmVersion::parse($target)->major.'.md';

        if (File::isFile($this->laravel->basePath($guide))) {
            $this->line("Read the upgrade notes: {$guide}");
        }

        return self::SUCCESS;
    }

    /**
     * Steps 5 to 9 of the upgrade.
     */
    private function upgrade(InstalledVersion $installedVersion): void
    {
        $this->runMigrations();

        foreach ($this->laravel->make(UpgradeStepRegistry::class)->pending() as $step) {
            $this->components->task("Upgrade step {$step->key()}", function () use ($step): void {
                $step->handle();

                CrmUpgradeStep::query()->create(['step' => $step->key(), 'version' => $step->version(), 'ran_at' => CarbonImmutable::now('UTC')]);
            });
        }

        $this->laravel->make(SyncPermissions::class)->handle();

        $applyPack = $this->laravel->make(ApplyPack::class);
        $packs = array_filter([PackRegistry::CORE, $installedVersion->pack()?->key]);

        foreach ($packs as $pack) {
            $this->printPackResult($applyPack->handle($pack, $installedVersion->answers()));
        }

        $this->laravel->make(Settings::class)->forget();
        $this->laravel->make(CustomFields::class)->forget();
        $this->laravel->make(RefreshAuthorization::class)->handle();
    }

    private function printPendingWork(string $installed, string $target): void
    {
        $this->components->info("Dry run: {$installed} to {$target}. Every check passed; nothing was changed.");

        $this->components->twoColumnDetail('Pending migrations', implode(', ', $this->pendingMigrations()) ?: 'none');
        $this->components->twoColumnDetail('Pending upgrade steps', implode(', ', array_map(
            fn (UpgradeStep $step): string => $step->key(),
            $this->laravel->make(UpgradeStepRegistry::class)->pending(),
        )) ?: 'none');

        $registry = $this->laravel->make(PackRegistry::class);
        $sections = $this->laravel->make(PackSectionRegistry::class);
        $pack = $this->laravel->make(InstalledVersion::class)->pack();
        $applyPack = $this->laravel->make(ApplyPack::class);

        foreach (array_filter([PackRegistry::CORE, $pack?->key]) as $key) {
            $preview = $applyPack->preview($key);
            $this->components->twoColumnDetail("Pack {$key}: new items", implode(', ', $preview['new']) ?: 'none');
            $this->printWaitingItems($preview['waiting']);
            $waiting = array_values(array_filter($registry->manifest($key)->sections, fn (string $section): bool => ! $sections->has($section)));
            $this->components->twoColumnDetail("Pack {$key}: sections waiting for their module", implode(', ', $waiting) ?: 'none');
        }
    }

    /**
     * @return list<string>
     */
    private function pendingMigrations(): array
    {
        $migrator = $this->laravel->make(Migrator::class);
        $files = $migrator->getMigrationFiles([...$migrator->paths(), $this->laravel->databasePath('migrations')]);

        return array_values(array_diff(array_keys($files), $migrator->getRepository()->getRan()));
    }
}
