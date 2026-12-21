<?php

namespace App\Modules\Platform\Enums;

/**
 * The kind of a `crm_releases` row (DES-0006 "Version store").
 */
enum ReleaseKind: string
{
    case Install = 'install';

    case Upgrade = 'upgrade';
}
