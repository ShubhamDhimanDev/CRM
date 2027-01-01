<?php

namespace App\Modules\Platform\Console\Commands;

use App\Modules\Platform\Actions\CopyBackupsOffServer;
use App\Modules\Platform\Actions\CreateBackup;
use App\Modules\Platform\Actions\PruneBackups;
use App\Modules\Platform\Console\Concerns\HoldsBackupLock;
use App\Modules\Platform\Data\BackupNotPossible;
use App\Modules\Platform\Enums\BackupReason;
use App\Modules\Platform\Events\BackupFailed;
use App\Modules\Platform\Notifications\BackupFailedAlert;
use App\Modules\Platform\Queries\Backups;
use App\Modules\Platform\Queries\OperatorAddresses;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Number;
use PDOException;
use Throwable;

/**
 * Makes a backup, copies it off the server when a storage is set up, and deletes
 * the ones that are no longer kept (TASK-0200). The scheduler runs it daily.
 *
 * A failure is logged, shown on the backups page, and sent to the operators
 * and to the people who may see that page.
 */
#[Signature('crm:backup {--reason=manual : Why it is made: daily, manual or deploy}')]
#[Description('Back up the database, the uploaded files and the settings of this install')]
class BackupCommand extends Command
{
    use HoldsBackupLock;

    public function handle(
        Backups $backups,
        CreateBackup $createBackup,
        PruneBackups $pruneBackups,
        CopyBackupsOffServer $copyBackupsOffServer,
        OperatorAddresses $operatorAddresses,
    ): int {
        $reason = BackupReason::tryFrom((string) $this->option('reason'));

        if ($reason === null) {
            $this->components->error('The reason is daily, manual or deploy.');

            return self::INVALID;
        }

        return $this->whileHoldingBackupLock(function () use ($reason, $backups, $createBackup, $pruneBackups, $copyBackupsOffServer, $operatorAddresses): int {
            $backups->forgetRequest();

            try {
                $backup = $createBackup->handle($reason);
                $this->components->info("Backup made: {$backup->path} (".Number::fileSize($backup->size, 1).').');

                $pruneBackups->handle();

                // A deploy does not wait for the copy, nor fail when the
                // storage is down; the next daily run copies this one too.
                if ($reason !== BackupReason::Deploy) {
                    $copyBackupsOffServer->handle();
                    $backups->forgetFailure();
                }
            } catch (Throwable $exception) {
                $this->reportFailure($exception, $backups, $operatorAddresses);

                return self::FAILURE;
            }

            return self::SUCCESS;
        });
    }

    private function reportFailure(Throwable $exception, Backups $backups, OperatorAddresses $operatorAddresses): void
    {
        $message = match (true) {
            $exception instanceof BackupNotPossible => $exception->getMessage(),
            $exception instanceof PDOException => 'The database did not answer. The log of the CRM has the details.',
            default => 'The backup stopped with an unexpected error. The log of the CRM has the details.',
        };

        $this->components->error($message);
        Log::error('A backup failed.', ['exception' => $exception]);

        // Each on its own: what broke the backup may break one of these too.
        foreach ([
            fn () => $backups->storeFailure($message),
            fn () => BackupFailed::dispatch($message),
            fn () => $operatorAddresses->all() === [] ? null : Notification::route('mail', $operatorAddresses->all())->notifyNow(new BackupFailedAlert($message)),
        ] as $tell) {
            try {
                $tell();
            } catch (Throwable $exception) {
                Log::error('Could not tell of a failed backup.', ['exception' => $exception]);
            }
        }
    }
}
