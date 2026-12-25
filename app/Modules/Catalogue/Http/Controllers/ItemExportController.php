<?php

namespace App\Modules\Catalogue\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalogue\Queries\ItemList;
use App\Modules\Platform\Actions\ExportList;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The catalogue list as a CSV file. `ExportList` checks the list's export
 * permission; the cost price is left out for a user who may not see it.
 */
class ItemExportController extends Controller
{
    public function __invoke(Request $request, ExportList $exportList): Response
    {
        return $exportList->handle($request, ItemList::KEY);
    }
}
