<?php

namespace App\Modules\Platform\Data;

/**
 * A backup taken apart in a temporary folder, checked and ready to be put
 * back (TASK-0200).
 */
final readonly class UnpackedBackup
{
    /**
     * @param  string  $engine  `mariadb` or `mysql`
     * @param  array<string, string|null>  $environment  The `.env` of the backup
     */
    public function __construct(
        public string $directory,
        public string $version,
        public string $engine,
        public string $createdAt,
        public array $environment,
    ) {}
}
