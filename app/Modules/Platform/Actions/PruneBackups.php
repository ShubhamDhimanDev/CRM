<?php

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Data\BackupFile;
use App\Modules\Platform\Data\BackupNotPossible;
use App\Modules\Platform\Queries\Backups;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;

/**
 * Deletes the backups that are no longer kept (`backup.keep`), here and on
 * the disk off the server (TASK-0200). Other files are never touched.
 */
class PruneBackups
{
    public function __construct(private readonly Backups $backups) {}

    /**
     * @throws BackupNotPossible
     */
    public function handle(): void
    {
        $directory = $this->backups->directory();
        $names = array_map(fn (BackupFile $backup): string => $backup->name(), $this->backups->all());

        foreach ($this->expired($names, CarbonImmutable::now('UTC')) as $name) {
            if (! File::delete(["{$directory}/{$name}", "{$directory}/{$name}.json"]) && file_exists("{$directory}/{$name}")) {
                throw new BackupNotPossible("The old backup {$name} could not be deleted.");
            }
        }
    }

    /**
     * @throws BackupNotPossible
     */
    public function handleDisk(Filesystem $disk): void
    {
        foreach ($this->expired($disk->files(), CarbonImmutable::now('UTC')) as $name) {
            if (! $disk->delete($name)) {
                throw new BackupNotPossible("The old backup {$name} could not be deleted off the server.");
            }
        }
    }

    /**
     * @param  array<array-key, string>  $names
     * @return list<string> The names of the backups that are not kept
     */
    public function expired(array $names, CarbonImmutable $now): array
    {
        $times = array_filter(array_combine($names, array_map(BackupFile::timeOf(...), $names)));
        uasort($times, fn (CarbonImmutable $a, CarbonImmutable $b): int => $b <=> $a);

        $allSince = $now->subDays(config()->integer('backup.keep.all_days'));
        $dailySince = $now->subDays(config()->integer('backup.keep.daily_days'));
        $weeklySince = $now->subWeeks(config()->integer('backup.keep.weekly_weeks'));

        $expired = [];
        $kept = [];

        foreach ($times as $name => $time) {
            // The newest of its day or week comes first and takes the place.
            $place = match (true) {
                $kept === [], $time >= $allSince => $name,
                $time >= $dailySince => $time->format('Y-m-d'),
                $time >= $weeklySince => $time->format('o-\WW'),
                default => null,
            };

            if ($place === null || isset($kept[$place])) {
                $expired[] = $name;
            } else {
                $kept[$place] = true;
            }
        }

        return $expired;
    }
}
