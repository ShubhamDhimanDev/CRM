<?php

namespace App\Modules\Activities\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A timeline entry was recorded, dispatched after commit (DES-0007 "First
 * response"). Pipelines uses it for a deal's first contact and last activity.
 */
final class ActivityLogged
{
    use Dispatchable;

    public function __construct(
        public readonly int $activityId,
        public readonly string $type,
        public readonly ?string $contextType,
        public readonly ?int $contextId,
        public readonly ?int $contactId,
        public readonly bool $countsAsContact,
        public readonly string $occurredAt,
    ) {}
}
