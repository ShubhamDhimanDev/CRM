<?php

namespace App\Modules\Notifications\Listeners;

use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Platform\Events\ExportFinished;
use App\Modules\Platform\Models\ExportRun;
use App\Modules\Platform\Queries\ListExport;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Tells a user that the CSV file they asked for is ready, with the link to
 * it, or that it failed (TASK-0066). It is here because Platform does not
 * know Notifications.
 */
class NotifyExportRequester implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    public const string TYPE = 'platform.export_finished';

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 60];

    public function __construct(
        private readonly NotifyUsers $notifyUsers,
        private readonly ListExport $listExport,
        private readonly Settings $settings,
    ) {}

    public function viaQueue(): string
    {
        return QueueName::Notifications->value;
    }

    public function handle(ExportFinished $event): void
    {
        $run = ExportRun::query()->with('requester')->find($event->exportRunId);

        if ($run === null) {
            return;
        }

        $this->notifyUsers->handle(self::TYPE, [$run->requester], $this->dataFor($run), "export:{$run->id}");
    }

    private function dataFor(ExportRun $run): NotificationData
    {
        $list = $this->listExport->label($run->exporter);

        if (! $run->isDownloadable()) {
            return new NotificationData(
                title: __('Export failed: :list', ['list' => $list]),
                body: __('The file could not be made. Open the list and export it again.'),
            );
        }

        $regional = $this->settings->get(RegionalSettings::class);

        return new NotificationData(
            title: __('Export ready: :list', ['list' => $list]),
            body: __(':count rows. You can download the file until :date.', [
                'count' => $run->row_count,
                'date' => (string) $run->expires_at?->setTimezone($regional->timezone)->format($regional->date_format->phpFormat()),
            ]),
            url: $run->downloadPath(),
            actionLabel: __('Download'),
        );
    }
}
