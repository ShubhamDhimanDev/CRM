<?php

namespace App\Modules\Notifications\Listeners;

use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Platform\Contracts\ImporterRegistry;
use App\Modules\Platform\Enums\ImportRunStatus;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Platform\Events\ImportFinished;
use App\Modules\Platform\Models\ImportRun;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Tells a user what became of their CSV import, with the link to its
 * page, which has the report (TASK-0065); not of one they cancelled themselves. It is here because
 * Platform does not know Notifications.
 */
class NotifyImportStarter implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    public const string TYPE = 'platform.import_finished';

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 60];

    public function __construct(
        private readonly NotifyUsers $notifyUsers,
        private readonly ImporterRegistry $importers,
    ) {}

    public function viaQueue(): string
    {
        return QueueName::Notifications->value;
    }

    public function handle(ImportFinished $event): void
    {
        $run = ImportRun::query()->with('starter')->find($event->importRunId);

        if ($run === null || ! in_array($run->status, [ImportRunStatus::Completed, ImportRunStatus::Failed], true)) {
            return;
        }

        // A failed import that goes on ends a second time.
        $this->notifyUsers->handle(self::TYPE, [$run->starter], $this->dataFor($run), "import:{$run->id}:{$run->status->value}:{$run->finished_at?->getTimestamp()}");
    }

    private function dataFor(ImportRun $run): NotificationData
    {
        $label = $this->importers->get($run->importer)?->label() ?? $run->original_filename;
        $counts = __(':created created, :updated updated, :rejected rejected.', [
            'created' => $run->created_count,
            'updated' => $run->updated_count,
            'rejected' => $run->rejected_count,
        ]);
        $title = $run->status === ImportRunStatus::Completed
            ? __('Import finished: :list', ['list' => $label])
            : __('Import stopped: :list', ['list' => $label]);
        $body = $run->status === ImportRunStatus::Completed
            ? $counts
            : __(':reason :done of :total rows were handled: :counts', [
                'reason' => (string) $run->failure_reason,
                'done' => $run->processed_rows,
                'total' => $run->total_rows,
                'counts' => $counts,
            ]);

        return new NotificationData(
            title: $title,
            body: $body,
            url: route('platform.imports.show', $run, absolute: false),
            actionLabel: __('Open the import'),
        );
    }
}
