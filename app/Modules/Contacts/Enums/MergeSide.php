<?php

namespace App\Modules\Contacts\Enums;

/**
 * Whose value a merge keeps (DES-0007 "Duplicates and merge").
 */
enum MergeSide: string
{
    case Survivor = 'survivor';
    case Merged = 'merged';
}
