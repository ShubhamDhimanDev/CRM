<?php

namespace App\Modules\Quotes\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Actions\ExportList;
use App\Modules\Quotes\Queries\QuoteList;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The quotes list as a CSV file. `ExportList` checks the list's export
 * permission.
 */
class QuoteExportController extends Controller
{
    public function __invoke(Request $request, ExportList $exportList): Response
    {
        return $exportList->handle($request, QuoteList::KEY);
    }
}
