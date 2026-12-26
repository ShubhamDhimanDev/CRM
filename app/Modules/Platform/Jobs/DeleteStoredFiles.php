<?php

namespace App\Modules\Platform\Jobs;

use App\Modules\Platform\Actions\StoreDocument;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Deletes files of erased records from the private disk (DES-0013), after the
 * transaction that erased them. A file that is gone already is fine; one that
 * cannot be deleted fails the job, so the operators are told.
 */
class DeleteStoredFiles implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * @var list<int>
     */
    public array $backoff = [60, 300, 1800, 7200];

    /**
     * @param  list<string>  $paths
     */
    public function __construct(public array $paths)
    {
        $this->onQueue(QueueName::Default->value);
        $this->afterCommit();
    }

    public function handle(): void
    {
        $disk = Storage::disk(StoreDocument::DISK);
        $failed = 0;

        foreach ($this->paths as $path) {
            if ($disk->exists($path) && ! $disk->delete($path)) {
                $failed++;
            }
        }

        if ($failed > 0) {
            throw new RuntimeException("{$failed} files of erased records could not be deleted.");
        }
    }
}
