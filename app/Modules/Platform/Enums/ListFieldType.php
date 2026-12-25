<?php

namespace App\Modules\Platform\Enums;

/**
 * What a list column shows and a list filter compares (DES-0005 "List
 * registry"); the frontend picks its cell and filter input by it.
 */
enum ListFieldType: string
{
    case Text = 'text';
    case Number = 'number';
    case Money = 'money';
    case Date = 'date';
    case Select = 'select';
    case Multi = 'multi';
    case Boolean = 'boolean';
    case User = 'user';
    case Team = 'team';
    case Tag = 'tag';
}
