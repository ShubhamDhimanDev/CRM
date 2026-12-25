<?php

namespace App\Modules\Activities\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A task was created, by a user or (null `createdBy`) by automation,
 * dispatched after commit (DES-0007 "Domain events").
 */
final readonly class TaskCreated
{
    use Dispatchable;

    public function __construct(
        public int $taskId,
        public int $ownerId,
        public ?int $createdBy,
        public ?string $contextType,
        public ?int $contextId,
    ) {}
}
