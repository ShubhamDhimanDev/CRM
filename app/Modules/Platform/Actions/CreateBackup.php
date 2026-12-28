<?php

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Console\DatabaseDump;
use App\Modules\Platform\Data\BackupFile;
use App\Modules\Platform\Data\BackupNotPossible;
use App\Modules\Platform\Enums\BackupReason;
use App\Modules\Platform\Queries\Backups;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Finder\Finder;
use ZipArchive;

/**
 * Makes one backup (TASK-0200): the database, the uploaded files, the keys
 * and the `.env` in one zip file, encrypted when a password is set.
 *
 * It is built in a temporary folder and only gets its name once the database
 * in it was read back and is the same, so a file with the name of a backup is
 * always a whole one. The caller holds the backup lock.
 */
class CreateBackup
{
    public const string DATABASE = 'database.sql';

    public const string MANIFEST = 'manifest.json';

    public const string ENVIRONMENT = 'env';

    /**
     * The folders with uploads and documents, below `storage/app`.
     *
     * @var list<string>
     */
    public const array FOLDERS = ['private', 'public'];

    /**
     * The keys of the Claude connection, below `storage`.
     *
     * @var list<string>
     */
    public const array KEYS = ['oauth-private.key', 'oauth-public.key'];

    private const int SPARE_BYTES = 200 * 1024 * 1024;

    public function __construct(
        private readonly Backups $backups,
        private readonly DatabaseDump $databaseDump,
    ) {}

    /**
     * @throws BackupNotPossible
     */
    public function handle(BackupReason $reason): BackupFile
    {
        if (! $this->backups->isSupported()) {
            throw new BackupNotPossible('Only MySQL and MariaDB databases can be backed up.');
        }

        $this->backups->prepareDirectory();
        $directory = realpath($this->backups->directory()) ?: throw new BackupNotPossible('The backup folder is not there.');
        $this->assertOutOfReach($directory);

        // Left behind by a run that was killed.
        foreach (glob("{$directory}/.unfinished-*") ?: [] as $unfinished) {
            File::deleteDirectory($unfinished);
        }

        $files = $this->files();
        $this->assertDiskHasRoom($directory, $files);

        $temporary = "{$directory}/.unfinished-".Str::random(12);
        File::makeDirectory($temporary, 0700);

        try {
            $this->databaseDump->write("{$temporary}/".self::DATABASE);
            $checksum = (string) hash_file('sha256', "{$temporary}/".self::DATABASE);

            // A file can be deleted while the archive is written; then it is written again.
            retry(2, fn () => $this->archive("{$temporary}/backup.zip", "{$temporary}/".self::DATABASE, $checksum, $this->files()), 1000);

            $createdAt = CarbonImmutable::now('UTC');

            while (file_exists($path = $directory.'/'.BackupFile::nameAt($createdAt))) {
                $createdAt = $createdAt->addSecond();
            }

            chmod("{$temporary}/backup.zip", 0600);
            File::move("{$temporary}/backup.zip", $path);
        } finally {
            File::deleteDirectory($temporary);
        }

        $version = config()->string('crm.version');
        $this->backups->storeDetails($path, ['reason' => $reason->value, 'version' => $version, 'encrypted' => $this->password() !== null, 'copied_off_server' => false]);

        return new BackupFile($path, $createdAt->startOfSecond(), (int) filesize($path), $reason, $version, $this->password() !== null);
    }

    /**
     * @param  array<string, string>  $files  Paths by their name in the archive
     */
    private function archive(string $path, string $database, string $checksum, array $files): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new BackupNotPossible('The backup folder cannot be written to.');
        }

        $zip->addFromString(self::MANIFEST, json_encode([
            'version' => config()->string('crm.version'),
            'engine' => $this->databaseDump->engine(),
            'created_at' => CarbonImmutable::now('UTC')->toIso8601String(),
            'database_sha256' => $checksum,
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

        $zip->addFile($database, self::DATABASE);

        foreach ($files as $name => $file) {
            $zip->addFile($file, $name);
        }

        $password = $this->password();

        if ($password !== null) {
            $zip->setPassword($password);

            for ($index = 0; $index < $zip->numFiles; $index++) {
                if (! $zip->setEncryptionIndex($index, ZipArchive::EM_AES_256)) {
                    throw new BackupNotPossible('The zip extension of PHP on this server cannot encrypt.');
                }
            }
        }

        if (! @$zip->close()) {
            throw new BackupNotPossible('The backup could not be written. The disk may be full, or a file cannot be read.');
        }

        $this->assertReadable($path, $checksum, count($files) + 2);
    }

    private function assertReadable(string $path, string $checksum, int $count): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true || $zip->numFiles !== $count) {
            throw new BackupNotPossible('The backup was written, but cannot be read back.');
        }

        $zip->setPassword((string) $this->password());
        $stream = $zip->getStream(self::DATABASE);
        $hash = hash_init('sha256');

        if ($stream !== false) {
            hash_update_stream($hash, $stream);
            fclose($stream);
        }

        $zip->close();

        if (hash_final($hash) !== $checksum) {
            throw new BackupNotPossible('The backup was written, but its database cannot be read back.');
        }
    }

    /**
     * @return array<string, string> Paths by their name in the archive
     */
    private function files(): array
    {
        $files = [];

        foreach (self::FOLDERS as $folder) {
            $root = storage_path("app/{$folder}");

            if (! is_dir($root)) {
                continue;
            }

            foreach (Finder::create()->files()->ignoreDotFiles(false)->ignoreVCS(false)->in($root) as $file) {
                $files["{$folder}/".str_replace('\\', '/', $file->getRelativePathname())] = $file->getPathname();
            }
        }

        foreach (self::KEYS as $key) {
            $files["keys/{$key}"] = storage_path($key);
        }

        $files[self::ENVIRONMENT] = app()->environmentFilePath();

        return array_filter($files, is_file(...));
    }

    /**
     * A backup holds everything, so it may not be where files are handed out.
     */
    private function assertOutOfReach(string $directory): void
    {
        foreach ([public_path(), storage_path('app/public'), storage_path('app/private')] as $served) {
            $served = realpath($served);

            if ($served !== false && str_starts_with("{$directory}/", "{$served}/")) {
                throw new BackupNotPossible('BACKUP_PATH is in a folder whose files can be opened in a browser. Choose another one.');
            }
        }
    }

    /**
     * A full disk would stop the database too, so there must be room for the
     * dump and an archive that does not get any smaller.
     *
     * @param  array<string, string>  $files
     */
    private function assertDiskHasRoom(string $directory, array $files): void
    {
        $needed = 2 * $this->databaseDump->size() + array_sum(array_map(fn (string $path): int => (int) @filesize($path), $files)) + self::SPARE_BYTES;
        $free = disk_free_space($directory);

        if ($free !== false && $free < $needed) {
            throw new BackupNotPossible('The disk has too little room for a backup: '.(int) ceil($needed / 1024 ** 2).' MB are needed, '.(int) ($free / 1024 ** 2).' MB are free.');
        }
    }

    private function password(): ?string
    {
        $password = config('backup.password');

        return is_string($password) && $password !== '' ? $password : null;
    }
}
