<?php

namespace App\Modules\Platform\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\BackupFile;
use App\Modules\Platform\Data\Settings\BackupSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Queries\Backups;
use App\Modules\Platform\Queries\OffServerDisk;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The backups of this install (TASK-0200). They hold everything, so they can
 * be seen here but not downloaded; restoring is for the server only. The
 * route authorises `platform.backup.manage`.
 */
class BackupController extends Controller
{
    public const string PERMISSION = 'platform.backup.manage';

    public function index(Backups $backups, OffServerDisk $offServerDisk, Settings $settings): Response
    {
        $regional = $settings->get(RegionalSettings::class);

        return Inertia::render('platform/admin/backups', [
            'backups' => array_map(fn (BackupFile $backup): array => [
                'name' => $backup->name(),
                'createdAt' => $backup->createdAt->toIso8601String(),
                'size' => $backup->size,
                'reason' => $backup->reason?->label(),
                'version' => $backup->version,
                'isEncrypted' => $backup->isEncrypted,
                'isCopiedOffServer' => $backup->isCopiedOffServer,
            ], $backups->all()),
            'status' => [
                'isSupported' => $backups->isSupported(),
                'isRequested' => $backups->isRequested(),
                'isLate' => $backups->isLate(),
                'lastFailure' => $backups->lastFailure(),
                'dailyTime' => $backups->dailyTime() === null ? null : now('UTC')->setTimeFromTimeString($backups->dailyTime())->toIso8601String(),
                'hasPassword' => $backups->hasPassword(),
                'leavesServer' => $offServerDisk->takesCopies(),
                'canLeaveServer' => $offServerDisk->isSetUp(),
                'isPlaceFixed' => $offServerDisk->isFixed(),
            ],
            'timezone' => $regional->timezone,
            'locale' => $regional->locale,
        ]);
    }

    /**
     * Where new backups are kept: on this server only, or also in the
     * connected storage.
     */
    public function update(Request $request, UpdateSettings $updateSettings, #[CurrentUser] User $user): RedirectResponse
    {
        $updateSettings->handle($user, BackupSettings::class, $request->validate(BackupSettings::rules()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Saved. It applies from the next backup on.')]);

        return to_route('platform.backups.index');
    }

    public function store(Backups $backups, RecordAudit $recordAudit): RedirectResponse
    {
        abort_unless($backups->isSupported(), 409);

        if (! $backups->isRequested()) {
            $backups->request();
            $recordAudit->handle(new AuditEntry(event: 'platform.backup.requested'));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The backup starts within a minute.')]);

        return to_route('platform.backups.index');
    }
}
