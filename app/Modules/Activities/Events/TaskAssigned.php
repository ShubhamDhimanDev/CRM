<?php

namespace App\Modules\Activities\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A task got an owner, when it was created or later, dispatched after commit
 * (DES-0007 "Domain events"). The owner can be the user who assigned it.
 */
final readonly class TaskAssigned
{
    use Dispatchable;

    public function __construct(
        public int $taskId,
        public int $ownerId,
        public ?int $assignedBy,
    ) {}
}
