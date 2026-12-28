<?php

namespace App\Modules\Reporting\Enums;

/**
 * The files a report can be exported as (#63).
 */
enum ReportFormat: string
{
    case Csv = 'csv';
    case Pdf = 'pdf';
}
