<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Queries\InvoiceList;
use App\Modules\Platform\Actions\ExportList;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The invoices list as a CSV file. `ExportList` checks the list's export
 * permission.
 */
class InvoiceExportController extends Controller
{
    public function __invoke(Request $request, ExportList $exportList): Response
    {
        return $exportList->handle($request, InvoiceList::KEY);
    }
}
