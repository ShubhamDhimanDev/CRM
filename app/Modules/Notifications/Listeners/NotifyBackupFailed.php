<?php

namespace App\Modules\Notifications\Listeners;

use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Platform\Events\BackupFailed;
use App\Modules\Platform\Queries\PermissionHolders;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Tells everybody who looks after the backups that one failed (TASK-0200),
 * at most once an hour. It is here because Platform does not know
 * Notifications.
 */
class NotifyBackupFailed implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    public const string TYPE = 'platform.backup_failed';

    public const string PERMISSION = 'platform.backup.manage';

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [60, 300];

    public function __construct(
        private readonly NotifyUsers $notifyUsers,
        private readonly PermissionHolders $permissionHolders,
    ) {}

    public function viaQueue(): string
    {
        return QueueName::Notifications->value;
    }

    public function handle(BackupFailed $event): void
    {
        $this->notifyUsers->handle(
            self::TYPE,
            $this->permissionHolders->activeUsersWith(self::PERMISSION),
            new NotificationData(
                title: __('Backup failed'),
                body: $event->message,
                url: route('platform.backups.index', absolute: false),
            ),
            'backup:'.now('UTC')->format('YmdH'),
        );
    }
}
