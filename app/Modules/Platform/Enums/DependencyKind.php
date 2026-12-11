<?php

namespace App\Modules\Platform\Enums;

/**
 * How one module depends on another (DES-0001 D6).
 */
enum DependencyKind: string
{
    /**
     * Calls the target's Actions or Queries or uses its Models; the target must stay enabled.
     */
    case Hard = 'hard';

    /**
     * Uses the target only after checking that it is enabled.
     */
    case Guarded = 'guarded';

    /**
     * Only listens to the target's events.
     */
    case Event = 'event';
}
