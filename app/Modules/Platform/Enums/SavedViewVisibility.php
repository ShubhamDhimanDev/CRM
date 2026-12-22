<?php

namespace App\Modules\Platform\Enums;

/**
 * Who sees a saved view (DES-0005 "Saved views"): only its owner, or
 * everyone who can view the list.
 */
enum SavedViewVisibility: string
{
    case Personal = 'personal';
    case Shared = 'shared';
}
