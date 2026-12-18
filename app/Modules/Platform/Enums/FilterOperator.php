<?php

namespace App\Modules\Platform\Enums;

/**
 * The list filter operators (DES-0005 C6, C8). Custom field types declare
 * which of them they support; saved views store the value.
 */
enum FilterOperator: string
{
    case Equals = 'equals';

    case NotEquals = 'not_equals';

    case Contains = 'contains';

    case StartsWith = 'starts_with';

    case LessThan = 'lt';

    case LessThanOrEqual = 'lte';

    case GreaterThan = 'gt';

    case GreaterThanOrEqual = 'gte';

    case Between = 'between';

    case On = 'on';

    case Before = 'before';

    case After = 'after';

    case Today = 'today';

    case LastDays = 'last_days';

    case NextDays = 'next_days';

    case IsAnyOf = 'is_any_of';

    case HasAnyOf = 'has_any_of';

    case HasAllOf = 'has_all_of';

    case HasNoneOf = 'has_none_of';

    case IsTrue = 'is_true';

    case IsFalse = 'is_false';

    case Empty = 'empty';

    case NotEmpty = 'not_empty';
}
