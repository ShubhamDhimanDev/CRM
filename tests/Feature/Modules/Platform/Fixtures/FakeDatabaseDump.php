<?php

namespace Tests\Feature\Modules\Platform\Fixtures;

use App\Modules\Platform\Console\DatabaseDump;
use App\Modules\Platform\Data\BackupNotPossible;

/**
 * Stands in for the programs of MySQL and MariaDB, so that the backup around
 * them is tested on SQLite too.
 */
class FakeDatabaseDump extends DatabaseDump
{
    public string $contents = "-- the database\n";

    public ?string $loaded = null;

    public string $engine = 'mariadb';

    public bool $fails = false;

    public function engine(): string
    {
        return $this->engine;
    }

    public function size(): int
    {
        return strlen($this->contents);
    }

    public function write(string $path): void
    {
        if ($this->fails) {
            throw new BackupNotPossible('The database could not be written out (exit code 2).');
        }

        file_put_contents($path, $this->contents);
    }

    public function load(string $path): void
    {
        $this->loaded = (string) file_get_contents($path);
    }
}
