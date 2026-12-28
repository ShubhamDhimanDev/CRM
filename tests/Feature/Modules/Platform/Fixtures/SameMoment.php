<?php

namespace Tests\Feature\Modules\Platform\Fixtures;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Runs work in several processes at the same moment, each with its own
 * connection, to see what the locks of a real database server do. SQLite has
 * one writer, so tests that use this only run on MariaDB or MySQL.
 *
 * Other processes see only what is committed, so use it with `CommittedData`.
 */
final class SameMoment
{
    private const int SECONDS_TO_WAIT = 30;

    public static function isPossible(): bool
    {
        return CommittedData::isNeeded() && function_exists('pcntl_fork') && function_exists('posix_kill');
    }

    /**
     * What each job returned, or the text of its exception, in the order of
     * the jobs.
     *
     * @param  list<Closure(): mixed>  $jobs
     * @return list<mixed>
     */
    public static function run(array $jobs): array
    {
        $directory = sys_get_temp_dir().'/same-moment-'.bin2hex(random_bytes(8));
        mkdir($directory);
        // A child must not end the connection of this process.
        DB::purge();
        $children = [];

        foreach ($jobs as $index => $job) {
            $child = pcntl_fork();

            if ($child === 0) {
                self::work($directory, $index, $job);
            }

            $children[$index] = $child;
        }

        self::wait(fn (): bool => count((array) glob("{$directory}/ready-*")) === count($jobs));
        touch("{$directory}/go");

        foreach ($children as $child) {
            pcntl_waitpid($child, $status);
        }

        $results = [];

        foreach (array_keys($jobs) as $index) {
            $result = json_decode((string) file_get_contents("{$directory}/result-{$index}"), true, flags: JSON_THROW_ON_ERROR);
            $results[] = is_array($result) ? ($result['value'] ?? null) : null;
        }

        array_map(unlink(...), (array) glob("{$directory}/*"));
        rmdir($directory);

        return $results;
    }

    /**
     * The child ends itself hard, so that it runs nothing of the test runner.
     */
    private static function work(string $directory, int $index, Closure $job): never
    {
        try {
            DB::reconnect();
            DB::select('select 1');
            touch("{$directory}/ready-{$index}");
            self::wait(fn (): bool => file_exists("{$directory}/go"));
            $value = $job();
            $value = $value instanceof Model ? $value->getKey() : $value;
        } catch (Throwable $exception) {
            $value = $exception::class.': '.$exception->getMessage();
        }

        file_put_contents("{$directory}/result-{$index}", json_encode(['value' => $value]));
        posix_kill(getmypid(), SIGKILL);
        exit;
    }

    /**
     * @param  Closure(): bool  $isDone
     */
    private static function wait(Closure $isDone): void
    {
        $until = microtime(true) + self::SECONDS_TO_WAIT;

        while (! $isDone()) {
            if (microtime(true) > $until) {
                throw new RuntimeException('The processes did not start in time.');
            }

            usleep(200);
            clearstatcache();
        }
    }
}
