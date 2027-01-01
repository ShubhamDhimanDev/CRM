<?php

namespace App\Modules\Platform\Queries;

use App\Modules\Platform\Data\BackupFile;
use App\Modules\Platform\Enums\BackupReason;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * The backups on this server and how the last run went (TASK-0200).
 *
 * All of it is in files in the backup folder and nothing in the database:
 * a restore would take the database back to before the backup, and a new
 * server has none yet.
 */
class Backups
{
    private const string STATE_FILE = 'state.json';

    private const string REQUEST_FILE = 'requested';

    /**
     * A daily backup older than this is late.
     */
    private const int LATE_AFTER_HOURS = 26;

    public function directory(): string
    {
        return rtrim(config()->string('backup.path'), '/');
    }

    /**
     * Only MySQL and MariaDB can be backed up; SQLite is for development.
     */
    public function isSupported(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }

    /**
     * Whether new backups are encrypted; others never leave the server.
     */
    public function hasPassword(): bool
    {
        return filled(config('backup.password'));
    }

    /**
     * The time of the daily backup (`HH:MM`, UTC), or null when it is off.
     */
    public function dailyTime(): ?string
    {
        $time = config('backup.time');

        return is_string($time) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) === 1 ? $time : null;
    }

    /**
     * @return list<BackupFile> Newest first
     */
    public function all(): array
    {
        $backups = [];

        foreach (glob($this->directory().'/crm-*.zip') ?: [] as $path) {
            $createdAt = BackupFile::timeOf(basename($path));

            if ($createdAt === null) {
                continue;
            }

            $details = $this->readJson("{$path}.json");

            $backups[] = new BackupFile(
                path: $path,
                createdAt: $createdAt,
                size: (int) @filesize($path),
                reason: BackupReason::tryFrom((string) ($details['reason'] ?? '')),
                version: isset($details['version']) ? (string) $details['version'] : null,
                isEncrypted: isset($details['encrypted']) ? (bool) $details['encrypted'] : null,
                isCopiedOffServer: (bool) ($details['copied_off_server'] ?? false),
            );
        }

        usort($backups, fn (BackupFile $a, BackupFile $b): int => $b->createdAt <=> $a->createdAt);

        return $backups;
    }

    /**
     * Whether the daily backup is on and the newest backup is too old.
     */
    public function isLate(): bool
    {
        $newest = $this->all()[0] ?? null;

        return $this->dailyTime() !== null && $newest !== null && $newest->createdAt->lt(now()->subHours(self::LATE_AFTER_HOURS));
    }

    /**
     * What went wrong in the last run, or null when it went well.
     *
     * @return array{at: string, message: string}|null
     */
    public function lastFailure(): ?array
    {
        $state = $this->readJson($this->directory().'/'.self::STATE_FILE);

        return isset($state['failed_at'], $state['message']) ? ['at' => (string) $state['failed_at'], 'message' => (string) $state['message']] : null;
    }

    public function storeFailure(string $message): void
    {
        $this->writeJson($this->directory().'/'.self::STATE_FILE, ['failed_at' => CarbonImmutable::now('UTC')->toIso8601String(), 'message' => $message]);
    }

    public function forgetFailure(): void
    {
        File::delete($this->directory().'/'.self::STATE_FILE);
    }

    /**
     * @param  array{reason: string, version: string, encrypted: bool, copied_off_server: bool}  $details
     */
    public function storeDetails(string $path, array $details): void
    {
        $this->writeJson("{$path}.json", $details);
    }

    public function markCopiedOffServer(BackupFile $backup): void
    {
        $this->writeJson("{$backup->path}.json", [...$this->readJson("{$backup->path}.json"), 'copied_off_server' => true]);
    }

    /**
     * Asks for a backup; the scheduler makes it within a minute, outside the
     * web server and the queue, whose time limits are too short for it.
     */
    public function request(): void
    {
        $this->prepareDirectory();
        File::put($this->directory().'/'.self::REQUEST_FILE, '');
    }

    public function isRequested(): bool
    {
        return is_file($this->directory().'/'.self::REQUEST_FILE);
    }

    public function forgetRequest(): void
    {
        File::delete($this->directory().'/'.self::REQUEST_FILE);
    }

    public function prepareDirectory(): void
    {
        File::ensureDirectoryExists($this->directory(), 0700);
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $path): array
    {
        $content = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($content) ? $content : [];
    }

    /**
     * @param  array<string, mixed>  $content
     */
    private function writeJson(string $path, array $content): void
    {
        $this->prepareDirectory();
        File::replace($path, json_encode($content, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), 0600);
    }
}
