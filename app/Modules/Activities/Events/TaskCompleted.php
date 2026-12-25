<?php

namespace App\Modules\Activities\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A task was completed, dispatched after commit (DES-0007 "Domain events").
 */
final readonly class TaskCompleted
{
    use Dispatchable;

    public function __construct(
        public int $taskId,
        public ?int $completedBy,
        public ?string $contextType,
        public ?int $contextId,
    ) {}
}
