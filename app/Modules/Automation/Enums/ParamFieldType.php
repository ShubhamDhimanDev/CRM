<?php

namespace App\Modules\Automation\Enums;

/**
 * The input an administrator changes a step parameter with (`Data\ParamField`).
 */
enum ParamFieldType: string
{
    case Text = 'text';

    /**
     * A whole number.
     */
    case Number = 'number';

    case Switch = 'switch';

    /**
     * One of the options of the field.
     */
    case Select = 'select';
}
