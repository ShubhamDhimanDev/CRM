<?php

namespace App\Modules\Contacts\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Two contacts became one (DES-0007 "Domain events"), dispatched after the
 * transaction commits: everything of the merged contact now belongs to the
 * survivor. Carries the ids only.
 */
final readonly class ContactsMerged
{
    use Dispatchable;

    public function __construct(
        public int $survivorId,
        public int $mergedId,
    ) {}
}
