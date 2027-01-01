<?php

namespace App\Modules\Platform\Console\Commands;

use App\Modules\Platform\Actions\CreateBackup;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Actions\RestoreBackup;
use App\Modules\Platform\Console\Concerns\HoldsBackupLock;
use App\Modules\Platform\Console\DatabaseDump;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\BackupFile;
use App\Modules\Platform\Data\BackupNotPossible;
use App\Modules\Platform\Data\CrmVersion;
use App\Modules\Platform\Data\UnpackedBackup;
use App\Modules\Platform\Enums\BackupReason;
use App\Modules\Platform\Queries\Backups;
use App\Modules\Platform\Queries\OffServerDisk;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Number;
use Throwable;

/**
 * Puts the CRM back to a backup (TASK-0200): the database, the uploaded files
 * and the keys. Also moves an install to a new server.
 *
 * Everything is checked before anything changes, and what is there now is
 * backed up first. When it fails halfway, the CRM stays closed.
 */
#[Signature('crm:restore
    {backup? : The name of a backup, or the path of a file; without it, the backups are listed}
    {--force : Do not ask}
    {--stay-closed : Leave the CRM in maintenance mode, to look at it first}')]
#[Description('Replace the database and the uploaded files by those of a backup')]
class RestoreCommand extends Command
{
    use HoldsBackupLock;

    private const string NOT_FOUND = 'There is no such backup. Run `php artisan crm:restore` for a list.';

    public function handle(Backups $backups, RestoreBackup $restoreBackup, CreateBackup $createBackup, DatabaseDump $databaseDump, RecordAudit $recordAudit, OffServerDisk $offServerDisk): int
    {
        if (! $backups->isSupported()) {
            $this->components->error('Only MySQL and MariaDB databases can be restored.');

            return self::FAILURE;
        }

        $name = $this->argument('backup');

        if (! is_string($name) || $name === '') {
            $this->listBackups($backups, $offServerDisk);

            return self::SUCCESS;
        }

        return $this->whileHoldingBackupLock(function () use ($name, $backups, $restoreBackup, $createBackup, $databaseDump, $recordAudit, $offServerDisk): int {
            $unpacked = null;
            $isClosed = false;

            try {
                $path = $this->locate($name, $backups, $offServerDisk);
                $unpacked = $this->unpack($path, $restoreBackup);
                $this->assertFits($unpacked, $databaseDump, $backups);

                $this->components->warn("Everything entered since {$unpacked->createdAt} is taken away: records, files and settings.");

                if (! $this->option('force') && ! $this->components->confirm('Go back to this backup?')) {
                    return self::FAILURE;
                }

                $wasClosed = $this->laravel->isDownForMaintenance();
                $isClosed = true;
                $this->callSilently('down', ['--retry' => 60]);

                if (Schema::getTables(Schema::getCurrentSchemaName()) !== []) {
                    $safety = $createBackup->handle(BackupReason::Restore);
                    $this->components->info("What is there now is kept as {$safety->name()}.");
                }

                $restoreBackup->handle($unpacked);
                $this->bringUpToDate();
                $recordAudit->handle(new AuditEntry(event: 'platform.backup.restored', subjectLabel: basename($path), context: ['made_at' => $unpacked->createdAt]));

                if ($wasClosed || $this->option('stay-closed')) {
                    $this->components->info('The backup is back. The CRM is still closed; open it with `php artisan up`.');
                } else {
                    $this->callSilently('up');
                    $this->components->info('The backup is back and the CRM is open. Everybody has to sign in again.');
                }

                return self::SUCCESS;
            } catch (Throwable $exception) {
                if (! $exception instanceof BackupNotPossible) {
                    report($exception);
                }

                $this->components->error($exception instanceof BackupNotPossible ? $exception->getMessage() : 'The restore stopped: '.class_basename($exception).'. The log of the CRM has the details.');
                $this->components->info($isClosed
                    ? 'The CRM stays closed. Fix the cause and restore again, this backup or the one made just before.'
                    : 'Nothing was changed.');

                return self::FAILURE;
            } finally {
                if ($unpacked !== null) {
                    $restoreBackup->discard($unpacked);
                }
            }
        });
    }

    private function listBackups(Backups $backups, OffServerDisk $offServerDisk): void
    {
        $this->table(['Backup', 'Made (UTC)', 'Why', 'CRM', 'Size'], array_map(fn (BackupFile $backup): array => [
            $backup->name(),
            $backup->createdAt->format('Y-m-d H:i'),
            $backup->reason?->label() ?? '',
            $backup->version ?? '',
            Number::fileSize($backup->size, 1),
        ], $backups->all()));

        $here = array_map(fn (BackupFile $backup): string => $backup->name(), $backups->all());

        try {
            $files = $offServerDisk->get()?->files() ?? [];
        } catch (Throwable $exception) {
            $files = [];
            $failure = $offServerDisk->failure('The backups off the server could not be listed.', $exception);
            Log::error($failure->getMessage(), ['exception' => $failure]);
            $this->components->warn($failure->getMessage());
        }

        $elsewhere = array_filter($files, fn (string $name): bool => BackupFile::timeOf($name) !== null && ! in_array($name, $here, true));

        if ($elsewhere !== []) {
            $this->line('Off the server only: '.implode(', ', $elsewhere));
        }

        $this->line('Go back to one with `php artisan crm:restore <backup>`.');
    }

    /**
     * A file on the server, or a backup that is only off the server, which is
     * fetched first.
     */
    private function locate(string $name, Backups $backups, OffServerDisk $offServerDisk): string
    {
        if (is_file($name)) {
            return $name;
        }

        $path = $backups->directory().'/'.basename($name);

        if (is_file($path)) {
            return $path;
        }

        if (BackupFile::timeOf($name) === null) {
            throw new BackupNotPossible(self::NOT_FOUND);
        }

        $backups->prepareDirectory();

        // Under another name until it is whole.
        try {
            $this->fetch($name, "{$path}.part", $offServerDisk->get());
        } catch (Throwable $exception) {
            File::delete("{$path}.part");
            $failure = $offServerDisk->failure('The copy off the server could not be fetched.', $exception);
            Log::error($failure->getMessage(), ['exception' => $failure]);

            throw $failure;
        }

        chmod("{$path}.part", 0600);
        File::move("{$path}.part", $path);

        return $path;
    }

    private function fetch(string $name, string $path, ?Filesystem $disk): void
    {
        if ($disk === null || ! $disk->exists($name)) {
            throw new BackupNotPossible(self::NOT_FOUND);
        }

        $this->components->info('Fetching the copy that is off the server.');
        $stream = $disk->readStream($name);

        if ($stream === null || file_put_contents($path, $stream) !== $disk->size($name)) {
            throw new BackupNotPossible('The copy off the server did not arrive whole. Try again.');
        }
    }

    /**
     * Asks for the password when the one in `.env` is not that of the backup.
     */
    private function unpack(string $path, RestoreBackup $restoreBackup): UnpackedBackup
    {
        $password = config('backup.password');

        try {
            return $restoreBackup->unpack($path, is_string($password) ? $password : null);
        } catch (BackupNotPossible $exception) {
            $answer = $this->input->isInteractive() ? $this->secret('The password of this backup, if it is not the one in .env') : null;

            if (! is_string($answer) || $answer === '') {
                throw $exception;
            }

            return $restoreBackup->unpack($path, $answer);
        }
    }

    private function assertFits(UnpackedBackup $backup, DatabaseDump $databaseDump, Backups $backups): void
    {
        $code = config()->string('crm.version');

        if (CrmVersion::parse($code)->isLowerThan(CrmVersion::parse($backup->version))) {
            throw new BackupNotPossible("The backup is of version {$backup->version} and the code is {$code}. Install that version or a newer one first.");
        }

        if ($backup->engine !== $databaseDump->engine()) {
            throw new BackupNotPossible("The backup is of a {$backup->engine} database and this server has {$databaseDump->engine()}. It can only go back into the same kind.");
        }

        $key = $backup->environment['APP_KEY'] ?? null;

        if ($key !== null && ! in_array($key, [config('app.key'), ...config()->array('app.previous_keys', [])], true)) {
            $copy = $backups->directory().'/env-of-backup';
            $backups->prepareDirectory();
            File::replace($copy, (string) file_get_contents("{$backup->directory}/".CreateBackup::ENVIRONMENT), 0600);

            throw new BackupNotPossible("The backup was made with another APP_KEY, without which connections and two-factor logins cannot be read. Its .env is now in {$copy}: copy APP_KEY and the VAPID_ values from there to .env, delete that file, run `php artisan optimize:clear` and restore again.");
        }
    }

    /**
     * A backup of an older release gets the newer tables, and nothing that was
     * remembered from the replaced data is used again.
     */
    private function bringUpToDate(): void
    {
        if ($this->call('crm:upgrade', ['--resume' => true, '--force' => true]) !== self::SUCCESS) {
            throw new BackupNotPossible('The backup is back, but its database could not be brought up to this version. Fix the cause and run `php artisan crm:upgrade --resume --force`, then `php artisan up`.');
        }

        $this->callSilently('cache:clear');
        $this->callSilently('queue:restart');
    }
}
