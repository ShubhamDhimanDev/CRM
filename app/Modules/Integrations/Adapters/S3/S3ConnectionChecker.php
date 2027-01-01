<?php

namespace App\Modules\Integrations\Adapters\S3;

use App\Modules\Integrations\Contracts\ConnectionChecker;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Platform\Queries\Backups;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Whether the bucket can be used for backups (DES-0004 "Health").
 *
 * A new or failing connection writes a small file, reads it and deletes it. A
 * working one is only asked for its list, so the hourly checks leave nothing
 * behind.
 */
class S3ConnectionChecker implements ConnectionChecker
{
    public function __construct(
        private readonly S3Backups $storage,
        private readonly Backups $backups,
    ) {}

    public function check(IntegrationConnection $connection): ConnectionCheckResult
    {
        if (! $this->backups->hasPassword()) {
            return ConnectionCheckResult::failed(__('Set BACKUP_PASSWORD on the server first. Backups leave the server only encrypted.'));
        }

        try {
            $disk = $this->storage->diskOf($connection);
            $disk->files();

            if ($connection->status !== ConnectionStatus::Active && ! $this->takesFiles($disk)) {
                return ConnectionCheckResult::failed(__('A file that was written did not come back the same.'));
            }

            return ConnectionCheckResult::passed();
        } catch (InvalidArgumentException $exception) {
            return ConnectionCheckResult::failed($exception->getMessage());
        } catch (Throwable $exception) {
            return ConnectionCheckResult::failed($this->storage->describe($exception));
        }
    }

    private function takesFiles(Filesystem $disk): bool
    {
        $name = 'connection-check-'.Str::lower(Str::random(16)).'.txt';
        $disk->put($name, $name);
        $isSame = $disk->get($name) === $name;
        $disk->delete($name);

        return $isSame;
    }
}
