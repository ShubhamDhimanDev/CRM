<?php

namespace App\Modules\Platform\Enums;

/**
 * What applying one pack item did (DES-0006 P5).
 */
enum PackRecordOutcome: string
{
    /**
     * The pack's values were written: a record was created, or an untouched
     * default (a role template label, a settings field never written) was set.
     */
    case Created = 'created';

    /**
     * A record with that key already existed or was already changed by
     * someone, so it was kept as it is.
     */
    case Adopted = 'adopted';
}
