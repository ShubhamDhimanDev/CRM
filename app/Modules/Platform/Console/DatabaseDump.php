<?php

namespace App\Modules\Platform\Console;

use App\Modules\Platform\Data\BackupNotPossible;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Pdo\Mysql;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Writes the database to an SQL file and reads one back (TASK-0200), with the
 * programs that come with MySQL and MariaDB. The CRM stays usable while a
 * dump is written: it reads one consistent state without locking tables.
 */
class DatabaseDump
{
    /**
     * Tables whose rows are left out. Sessions and caches are worthless later,
     * and queued jobs would run a second time after a restore.
     *
     * @var list<string>
     */
    public const array WITHOUT_ROWS = ['cache', 'cache_locks', 'sessions', 'jobs', 'job_batches'];

    /**
     * The last line of a dump that is complete.
     */
    private const string COMPLETED = '-- Dump completed';

    /**
     * `mariadb` or `mysql`, by the server itself: MariaDB works with either
     * driver.
     */
    public function engine(): string
    {
        return $this->isMariaDb((string) DB::scalar('select version()')) ? 'mariadb' : 'mysql';
    }

    /**
     * The size of the database in bytes, about.
     */
    public function size(): int
    {
        return (int) DB::scalar('select coalesce(sum(data_length), 0) from information_schema.tables where table_schema = ?', [$this->database()]);
    }

    /**
     * @throws BackupNotPossible
     */
    public function write(string $path): void
    {
        $program = $this->program('backup.dump_binary', ['mariadb' => 'mariadb-dump', 'mysql' => 'mysqldump']);
        $tables = array_map(fn (string $table): string => $this->connection()->getTablePrefix().$table, self::WITHOUT_ROWS);

        $this->withOptionsFile(function (string $optionsFile) use ($path, $program, $tables): void {
            $command = [
                $program,
                "--defaults-file={$optionsFile}",
                '--single-transaction',
                '--quick',
                '--hex-blob',
                '--no-tablespaces',
                '--default-character-set=utf8mb4',
                ...$this->isMariaDb($this->versionOf($program)) ? [] : ['--set-gtid-purged=OFF', '--column-statistics=0'],
            ];

            $ignored = array_map(fn (string $table): string => "--ignore-table={$this->database()}.{$table}", $tables);

            $this->appendDump([...$command, ...$ignored, $this->database()], $path);
            $this->appendDump([...$command, '--no-data', $this->database(), ...$tables], $path);
        });
    }

    /**
     * Replaces everything in the database by the dump.
     *
     * @throws BackupNotPossible
     */
    public function load(string $path): void
    {
        $program = $this->program('backup.client_binary', ['mariadb' => 'mariadb', 'mysql' => 'mysql']);

        $this->withOptionsFile(function (string $optionsFile) use ($path, $program): void {
            DB::connection()->getSchemaBuilder()->dropAllTables();
            DB::purge();

            $input = fopen($path, 'r');

            try {
                $process = new Process([$program, "--defaults-file={$optionsFile}", '--default-character-set=utf8mb4', $this->database()], input: $input, timeout: null);
                $process->run();
            } finally {
                if (is_resource($input)) {
                    fclose($input);
                }
            }

            if (! $process->isSuccessful()) {
                $this->fail($process, 'The database could not be put back');
            }
        });
    }

    /**
     * Appends the output of a dump program to the file.
     *
     * @param  list<string>  $command
     */
    private function appendDump(array $command, string $path): void
    {
        $file = fopen($path, 'a') ?: throw new BackupNotPossible('The backup folder cannot be written to.');
        $end = '';
        $isWritten = true;

        try {
            $process = new Process($command, timeout: null);
            $process->disableOutput();
            $errors = '';
            $process->run(function (string $type, string $output) use ($file, &$end, &$errors, &$isWritten): void {
                if ($type === Process::ERR) {
                    $errors = substr($errors.$output, 0, 2000);

                    return;
                }

                $isWritten = $isWritten && fwrite($file, $output) === strlen($output);
                $end = substr($end.$output, -200);
            });
        } finally {
            fclose($file);
        }

        if (! $isWritten) {
            throw new BackupNotPossible('The backup could not be written. The disk may be full.');
        }

        if (! $process->isSuccessful() || ! str_contains($end, self::COMPLETED)) {
            $this->fail($process, 'The database could not be written out', $errors);
        }
    }

    /**
     * What the program said goes to the log only; it can hold record data.
     */
    private function fail(Process $process, string $message, ?string $errors = null): never
    {
        Log::error("{$message}.", ['exit_code' => $process->getExitCode(), 'output' => $errors ?? substr($process->getErrorOutput(), 0, 2000)]);

        throw new BackupNotPossible("{$message} (exit code {$process->getExitCode()}). The log of the CRM has the details.");
    }

    /**
     * The program for this server, or the one of its sibling: both can talk
     * to either server.
     *
     * @param  array{mariadb: string, mysql: string}  $names
     */
    private function program(string $configKey, array $names): string
    {
        $configured = config($configKey);

        if (is_string($configured) && is_executable($configured)) {
            return $configured;
        }

        $names = $this->engine() === 'mariadb' ? [$names['mariadb'], $names['mysql']] : [$names['mysql'], $names['mariadb']];

        foreach (is_string($configured) ? [$configured] : $names as $name) {
            $program = (new ExecutableFinder)->find($name, extraDirs: ['/usr/bin', '/usr/local/bin']);

            if ($program !== null) {
                return $program;
            }
        }

        throw new BackupNotPossible("The program {$names[0]} is not on the server. It comes with the database client package.");
    }

    private function versionOf(string $program): string
    {
        $process = new Process([$program, '--version']);
        $process->run();

        return $process->getOutput();
    }

    private function isMariaDb(string $version): bool
    {
        return stripos($version, 'mariadb') !== false;
    }

    /**
     * Gives the sign-in to a program in a file only this user can read: a
     * password on the command line is there for everybody on the server.
     *
     * @param  callable(string): void  $work
     */
    private function withOptionsFile(callable $work): void
    {
        $config = $this->connection()->getConfig();
        $config = is_array($config) ? $config : [];
        $caFile = $config['options'][Mysql::ATTR_SSL_CA] ?? null;

        $options = array_filter([
            'host' => $config['host'] ?? null,
            'port' => $config['port'] ?? null,
            'socket' => $config['unix_socket'] ?? null,
            'user' => $config['username'] ?? null,
            'password' => $config['password'] ?? null,
            'ssl-ca' => $caFile,
        ], fn (mixed $value): bool => (is_string($value) || is_int($value)) && $value !== '');

        $lines = ['[client]'];

        foreach ($options as $name => $value) {
            $lines[] = $name.'="'.addcslashes((string) $value, '\\"').'"';
        }

        // tempnam() makes the file readable for this user only.
        $path = tempnam(sys_get_temp_dir(), 'crm') ?: throw new BackupNotPossible('The folder for temporary files cannot be written to.');

        try {
            File::put($path, implode("\n", $lines)."\n");
            $work($path);
        } finally {
            File::delete($path);
        }
    }

    private function database(): string
    {
        return $this->connection()->getDatabaseName();
    }

    private function connection(): Connection
    {
        return DB::connection();
    }
}
