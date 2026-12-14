<?php

namespace App\Modules\Platform\Enums;

/**
 * When tax is rounded to the currency's minor units (`platform.tax.rounding`,
 * DES-0009 calculator step 4).
 */
enum TaxRounding: string
{
    /**
     * Tax is worked out and rounded on each line.
     */
    case PerLine = 'per_line';

    /**
     * Tax is worked out and rounded once per tax rate over the whole document.
     */
    case PerDocument = 'per_document';
}
