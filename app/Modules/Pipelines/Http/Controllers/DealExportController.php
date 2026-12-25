<?php

namespace App\Modules\Pipelines\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Pipelines\Queries\DealList;
use App\Modules\Platform\Actions\ExportList;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The deals list as a CSV file (TASK-0066). `ExportList` checks the list's
 * export permission.
 */
class DealExportController extends Controller
{
    public function __invoke(Request $request, ExportList $exportList): Response
    {
        return $exportList->handle($request, DealList::KEY);
    }
}
