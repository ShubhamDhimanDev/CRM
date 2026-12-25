<?php

namespace App\Modules\Communications\Enums;

/**
 * How the value of a merge field is written (DES-0008 "Templates and merge
 * fields").
 */
enum MergeFieldType: string
{
    case Text = 'text';

    /**
     * A day: a `Y-m-d` string, or a moment whose day in the install's timezone counts.
     */
    case Date = 'date';

    /**
     * A moment, written in the install's timezone.
     */
    case DateTime = 'date_time';

    /**
     * A `Money` in the install's currency.
     */
    case Money = 'money';

    /**
     * A web address; the only type that may be the target of a link.
     */
    case Url = 'url';
}
