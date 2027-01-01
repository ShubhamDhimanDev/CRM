<?php

namespace App\Modules\Platform\Contracts;

use App\Modules\Platform\Data\BackupNotPossible;
use Illuminate\Contracts\Filesystem\Filesystem;
use Throwable;

/**
 * Storage outside this server that takes copies of the backups (TASK-0201).
 * Integrations implements it and tags it; `Queries\OffServerDisk` finds it.
 */
interface BackupStorage
{
    /**
     * Whether an account is connected, also when its last check failed: then
     * the copies are tried and the failure is reported.
     */
    public function isConnected(): bool;

    /**
     * Must throw when a file cannot be read or written, and is used for
     * nothing but the backups of this install.
     *
     * @throws BackupNotPossible when it cannot be used
     */
    public function disk(): Filesystem;

    /**
     * Why the disk failed, as a sentence for administrators and the log. It
     * holds no keys and no text of the provider, which may repeat them.
     */
    public function describe(Throwable $exception): string;
}
