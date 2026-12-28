<?php

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Console\DatabaseDump;
use App\Modules\Platform\Data\BackupNotPossible;
use App\Modules\Platform\Data\UnpackedBackup;
use Dotenv\Dotenv;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Puts a backup back (TASK-0200), in two steps: `unpack()` reads and checks
 * all of it without changing anything, `handle()` replaces the database, the
 * uploaded files and the keys. The `.env` of the install is left alone.
 */
class RestoreBackup
{
    public function __construct(private readonly DatabaseDump $databaseDump) {}

    /**
     * @throws BackupNotPossible when the file is damaged, is no backup or has another password
     */
    public function unpack(string $path, ?string $password): UnpackedBackup
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new BackupNotPossible('The file is not a backup, or it is damaged.');
        }

        // Left behind by a run that was killed.
        foreach (glob(storage_path('app/.restore-*')) ?: [] as $unfinished) {
            File::deleteDirectory($unfinished);
        }

        // Beside the files it replaces, so that they can be swapped by renaming.
        $directory = storage_path('app/.restore-'.Str::random(12));
        File::makeDirectory($directory, 0700);

        try {
            $zip->setPassword((string) $password);

            if (! @$zip->extractTo($directory)) {
                throw new BackupNotPossible('The backup cannot be opened: it has another password, or it is damaged.');
            }

            $manifest = json_decode((string) @file_get_contents("{$directory}/".CreateBackup::MANIFEST), true);
            $database = "{$directory}/".CreateBackup::DATABASE;

            if (! is_array($manifest) || ! isset($manifest['version'], $manifest['engine'], $manifest['created_at'], $manifest['database_sha256']) || ! is_file($database)) {
                throw new BackupNotPossible('The file is not a backup of this CRM.');
            }

            if (hash_file('sha256', $database) !== $manifest['database_sha256']) {
                throw new BackupNotPossible('The database in the backup is damaged.');
            }

            $environment = "{$directory}/".CreateBackup::ENVIRONMENT;

            return new UnpackedBackup(
                directory: $directory,
                version: (string) $manifest['version'],
                engine: (string) $manifest['engine'],
                createdAt: (string) $manifest['created_at'],
                environment: is_file($environment) ? Dotenv::parse((string) file_get_contents($environment)) : [],
            );
        } catch (BackupNotPossible $exception) {
            File::deleteDirectory($directory);

            throw $exception;
        } finally {
            $zip->close();
        }
    }

    /**
     * @throws BackupNotPossible
     */
    public function handle(UnpackedBackup $backup): void
    {
        $this->databaseDump->load("{$backup->directory}/".CreateBackup::DATABASE);

        foreach (CreateBackup::FOLDERS as $folder) {
            $this->replaceFolder("{$backup->directory}/{$folder}", storage_path("app/{$folder}"), "{$backup->directory}/replaced-{$folder}");
        }

        foreach (CreateBackup::KEYS as $key) {
            if (is_file("{$backup->directory}/keys/{$key}")) {
                chmod("{$backup->directory}/keys/{$key}", 0600);
                File::move("{$backup->directory}/keys/{$key}", storage_path($key));
            }
        }
    }

    public function discard(UnpackedBackup $backup): void
    {
        File::deleteDirectory($backup->directory);
    }

    /**
     * A folder that is not in the backup had no files in it then.
     */
    private function replaceFolder(string $from, string $to, string $replaced): void
    {
        File::ensureDirectoryExists($from);

        $isMovedAway = ! is_dir($to) || @rename($to, $replaced);

        if ($isMovedAway && @rename($from, $to)) {
            return;
        }

        if (is_dir($replaced)) {
            @rename($replaced, $to);
        }

        throw new BackupNotPossible("The database is back, but the files in {$to} could not be replaced. Check who owns that folder and restore again.");
    }
}
